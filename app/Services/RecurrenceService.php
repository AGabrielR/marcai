<?php

namespace App\Services;

use App\Enums\BookingChannel;
use App\Enums\AppointmentStatus;
use App\Enums\RecurrenceFrequency;
use App\Models\Appointment;
use App\Models\AppointmentSeries;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecurrenceService
{
    public function __construct(
        protected AvailabilityService $availability,
        protected CustomerService $customers,
        protected ClubService $clubs,
        protected AppointmentService $appointments,
    ) {}

    public function dates(RecurrenceFrequency $frequency, string $startsOn, int $occurrences): array
    {
        $start = CarbonImmutable::parse($startsOn);
        $dates = [];

        for ($i = 0; $i < $occurrences; $i++) {
            $dates[] = match ($frequency) {
                RecurrenceFrequency::Diaria => $start->addDays($i),
                RecurrenceFrequency::Semanal => $start->addWeeks($i),
                RecurrenceFrequency::Quinzenal => $start->addWeeks($i * 2),
                RecurrenceFrequency::Mensal => $start->addMonthsNoOverflow($i),
            };
        }

        return array_map(fn (CarbonImmutable $date) => $date->toDateString(), $dates);
    }

    public function preview(Tenant $tenant, array $data): array
    {
        $service = $this->resolveService($tenant, $data['service_id']);
        $location = $this->resolveLocation($tenant, $data['location_id'] ?? null);
        $professional = $this->resolveProfessional($tenant, $data['professional_id'] ?? null);

        $frequency = RecurrenceFrequency::from((int) ($data['frequency'] ?? RecurrenceFrequency::Semanal->value));
        $dates = $this->dates($frequency, $data['scheduled_date'], (int) ($data['occurrences'] ?? 1));
        $time = substr($data['start_time'], 0, 5);

        return array_map(function (string $date) use ($tenant, $service, $location, $professional, $time) {
            $available = $this->availability->isSlotAvailable($tenant, $service, $date, $time, $location, $professional);

            return [
                'date' => $date,
                'time' => $time,
                'available' => $available,
            ];
        }, $dates);
    }

    public function create(Tenant $tenant, array $data): array
    {
        $service = $this->resolveService($tenant, $data['service_id']);
        $location = $this->resolveLocation($tenant, $data['location_id'] ?? null);
        $professional = $this->resolveProfessional($tenant, $data['professional_id'] ?? null);

        $occurrences = max(1, (int) ($data['occurrences'] ?? 1));
        $frequency = RecurrenceFrequency::from((int) ($data['frequency'] ?? RecurrenceFrequency::Semanal->value));
        $time = substr($data['start_time'], 0, 5);
        $dates = $occurrences > 1
            ? $this->dates($frequency, $data['scheduled_date'], $occurrences)
            : [$data['scheduled_date']];

        $created = [];
        $skipped = [];

        DB::transaction(function () use ($tenant, $data, $service, $location, $professional, $frequency, $occurrences, $time, $dates, &$created, &$skipped) {
            $series = null;
            $customer = $this->customers->resolve(
                $tenant,
                $data['customer_phone'],
                $data['customer_name'],
                $data['customer_email'] ?? null
            );

            if ($occurrences > 1) {
                $series = AppointmentSeries::create([
                    'tenant_id' => $tenant->id,
                    'customer_id' => $customer?->id,
                    'service_id' => $service->id,
                    'location_id' => $location?->id,
                    'professional_id' => $professional?->id,
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'customer_email' => $data['customer_email'] ?? null,
                    'frequency' => $frequency,
                    'occurrences' => $occurrences,
                    'starts_on' => $dates[0],
                    'ends_on' => end($dates),
                    'start_time' => $time.':00',
                    'notes' => $data['notes'] ?? null,
                ]);
            }

            foreach ($dates as $date) {
                $this->availability->forgetDate($tenant, $date);

                if (! $this->availability->isSlotAvailable($tenant, $service, $date, $time, $location, $professional)) {
                    $skipped[] = $date;

                    continue;
                }

                $created[] = $appointment = Appointment::create($this->appointments->withPromotion($tenant, $service, $date, null, [
                    'tenant_id' => $tenant->id,
                    'customer_id' => $customer?->id,
                    'service_id' => $service->id,
                    'location_id' => $location?->id,
                    'professional_id' => $professional?->id,
                    'series_id' => $series?->id,
                    'code' => $this->generateCode(),
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'customer_email' => $data['customer_email'] ?? null,
                    'scheduled_date' => $date,
                    'start_time' => $time.':00',
                    'end_time' => $this->availability->endTimeFor($tenant, $service, $time),
                    'slots' => $service->slots,
                    'price' => $service->price,
                    'status' => AppointmentStatus::Confirmado,
                    'channel' => BookingChannel::Painel,
                    'notes' => $data['notes'] ?? null,
                ]));

                $this->clubs->cover($appointment);
                $this->availability->forgetDate($tenant, $date);
            }

            if ($created === []) {
                throw ValidationException::withMessages([
                    'start_time' => 'Nenhuma das datas escolhidas está livre. Ajuste o horário ou a recorrência.',
                ]);
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }

    public function delete(AppointmentSeries $series, bool $futureOnly = true): int
    {
        $query = $series->appointments();

        if ($futureOnly) {
            $query->whereDate('scheduled_date', '>=', now($series->tenant->timezone)->toDateString());
        }

        $appointments = $query->get();

        foreach ($appointments as $appointment) {
            $this->availability->forgetDate($series->tenant, $appointment->scheduled_date->toDateString());
            $appointment->delete();
        }

        $series->delete();

        return $appointments->count();
    }

    protected function resolveService(Tenant $tenant, int $id): Service
    {
        return Service::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->findOrFail($id);
    }

    protected function resolveLocation(Tenant $tenant, ?int $id): ?Location
    {
        if (! $id || ! $tenant->usesLocations()) {
            return null;
        }

        return Location::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->findOrFail($id);
    }

    protected function resolveProfessional(Tenant $tenant, ?int $id): ?Professional
    {
        if (! $id || ! $tenant->usesProfessionals()) {
            return null;
        }

        return Professional::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->findOrFail($id);
    }

    protected function generateCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (Appointment::withoutGlobalScope('tenant')->where('code', $code)->withTrashed()->exists());

        return $code;
    }
}
