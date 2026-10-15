<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\Weekday;
use App\Events\ClubAlert;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\ClubCharge;
use App\Models\ClubPlan;
use App\Models\ClubMembership;
use App\Models\ClubStandingOrder;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StandingOrderService
{
    public const DAYS_AHEAD = 7;

    public const FIXED_DAYS_AHEAD = 90;

    public function __construct(
        protected OrderService $orders,
        protected TenantContext $context,
        protected ClubService $clubs,
        protected RecurrenceService $recurrence,
        protected AppointmentService $appointments,
    ) {}

    public function getAll(): Collection
    {
        return ClubStandingOrder::query()->with(['items.product', 'location'])->orderBy('weekday')->orderBy('start_time')->get();
    }

    public function findOrFail(int $id): ClubStandingOrder
    {
        return ClubStandingOrder::query()->findOrFail($id);
    }

    public function forMembership(ClubMembership $membership): Collection
    {
        return $membership->standingOrders()
            ->with(['items.product', 'location', 'service', 'professional'])
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get();
    }

    public function create(ClubMembership $membership, array $data): ClubStandingOrder
    {
        $products = $this->sellsProducts($membership->tenant_id);
        $items = $products ? $this->pullItems($data) : [];

        $standing = DB::transaction(function () use ($membership, $data, $items, $products) {
            $standing = ClubStandingOrder::create($this->normalize($data, $products) + [
                'tenant_id' => $membership->tenant_id,
                'club_membership_id' => $membership->id,
            ]);

            $this->syncItems($standing, $items);

            return $standing;
        });

        $this->warn($standing, $this->generateFor($standing->refresh()));

        return $standing->load('items.product');
    }

    public function update(ClubStandingOrder $standing, array $data): ClubStandingOrder
    {
        $products = $this->sellsProducts($standing->tenant_id);
        $items = $products && array_key_exists('items', $data) ? $this->pullItems($data) : null;

        DB::transaction(function () use ($standing, $data, $items, $products) {
            $standing->update($this->normalize($data, $products) + ($products ? [] : ['generated_until' => null]));

            if ($items !== null) {
                $this->syncItems($standing, $items);
            }
        });

        $this->warn($standing, $this->generateFor($standing->refresh()));

        return $standing->load('items.product');
    }

    public function delete(ClubStandingOrder $standing): void
    {
        $standing->delete();
    }

    public function toggleActive(ClubStandingOrder $standing): ClubStandingOrder
    {
        $standing->update(['active' => ! $standing->active]);

        if ($standing->active) {
            $this->warn($standing, $this->generateFor($standing->refresh()));
        }

        return $standing->refresh();
    }

    protected function warn(ClubStandingOrder $standing, array $result): array
    {
        $tenant = Tenant::query()->find($standing->tenant_id);

        if ($tenant && ! $tenant->sellsProducts() && $result['skipped'] !== []) {
            ClubAlert::dispatch($tenant, skipped: $result['skipped']);
        }

        return $result;
    }

    protected function sellsProducts(int $tenantId): bool
    {
        return (bool) Tenant::query()->find($tenantId)?->sellsProducts();
    }

    protected function normalize(array $data, bool $products = true): array
    {
        if (! $products) {
            return array_filter([
                'weekday' => isset($data['weekday']) ? (int) $data['weekday'] : null,
                'start_time' => isset($data['start_time']) ? substr($data['start_time'], 0, 5).':00' : null,
                'service_id' => isset($data['service_id']) ? (int) $data['service_id'] : null,
                'professional_id' => ! empty($data['professional_id']) ? (int) $data['professional_id'] : null,
                'location_id' => $data['location_id'] ?? null,
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : null,
            ], fn ($value, $key) => $value !== null || in_array($key, ['professional_id', 'location_id'], true), ARRAY_FILTER_USE_BOTH);
        }

        $fulfillment = FulfillmentType::from((int) ($data['fulfillment'] ?? FulfillmentType::Retirada->value));

        return array_filter([
            'weekday' => isset($data['weekday']) ? (int) $data['weekday'] : null,
            'start_time' => isset($data['start_time']) ? substr($data['start_time'], 0, 5).':00' : null,
            'fulfillment' => $fulfillment,
            'delivery_address' => $fulfillment->requiresAddress() ? trim((string) ($data['delivery_address'] ?? '')) : null,
            'location_id' => $data['location_id'] ?? null,
            'active' => array_key_exists('active', $data) ? (bool) $data['active'] : null,
        ], fn ($value, $key) => $value !== null || in_array($key, ['delivery_address', 'location_id'], true), ARRAY_FILTER_USE_BOTH);
    }

    protected function pullItems(array &$data): array
    {
        $items = collect($data['items'] ?? [])
            ->map(fn ($item) => ['service_id' => (int) ($item['service_id'] ?? 0), 'quantity' => (int) ($item['quantity'] ?? 0)])
            ->filter(fn ($item) => $item['service_id'] > 0 && $item['quantity'] > 0)
            ->groupBy('service_id')
            ->map(fn ($rows, $id) => ['service_id' => (int) $id, 'quantity' => (int) $rows->sum('quantity')])
            ->values()
            ->all();

        unset($data['items']);

        $known = Service::query()->whereIn('id', array_column($items, 'service_id'))->pluck('id')->all();

        return array_values(array_filter($items, fn ($item) => in_array($item['service_id'], $known, true)));
    }

    protected function syncItems(ClubStandingOrder $standing, array $items): void
    {
        $standing->items()->delete();

        foreach ($items as $item) {
            $standing->items()->create($item);
        }
    }

    public function generate(?CarbonImmutable $now = null): array
    {
        $digest = [];

        ClubStandingOrder::query()
            ->withoutGlobalScope('tenant')
            ->active()
            ->whereHas('membership', fn ($query) => $query->withoutGlobalScope('tenant')->covering())
            ->with(['membership.customer', 'items'])
            ->orderBy('tenant_id')
            ->get()
            ->each(function (ClubStandingOrder $standing) use (&$digest, $now) {
                $result = $this->generateFor($standing, $now);

                if ($result['created'] === [] && $result['skipped'] === []) {
                    return;
                }

                $digest[$standing->tenant_id] ??= ['tenant' => Tenant::query()->find($standing->tenant_id), 'created' => [], 'skipped' => []];
                $digest[$standing->tenant_id]['created'] = array_merge($digest[$standing->tenant_id]['created'], $result['created']);
                $digest[$standing->tenant_id]['skipped'] = array_merge($digest[$standing->tenant_id]['skipped'], $result['skipped']);
            });

        return array_values($digest);
    }

    public function generateFor(ClubStandingOrder $standing, ?CarbonImmutable $now = null): array
    {
        $result = ['created' => [], 'skipped' => []];
        $tenant = Tenant::query()->find($standing->tenant_id);
        $membership = $standing->membership()->with('customer')->first();
        $customer = $membership?->customer;

        if ($tenant && ! $tenant->sellsProducts() && $membership) {
            return $standing->active ? $this->generateForMembership($membership, $now) : $result;
        }

        if (! $standing->active || ! $tenant || ! $tenant->active || ! $tenant->sellsProducts()
            || ! $membership || ! $membership->status->covers() || ! $customer) {
            return $result;
        }

        $today = ($now ?? CarbonImmutable::now($tenant->timezone))->setTimezone($tenant->timezone)->startOfDay();
        $previous = $this->context->current();
        $this->context->set($tenant);

        try {
            for ($offset = 1; $offset <= self::DAYS_AHEAD; $offset++) {
                $date = $today->addDays($offset);

                if ($date->dayOfWeek !== $standing->weekday->value || $date->lt(CarbonImmutable::parse($membership->started_on->toDateString()))) {
                    continue;
                }

                if (Appointment::withoutGlobalScope('tenant')->withTrashed()
                    ->where('club_standing_order_id', $standing->id)
                    ->whereDate('scheduled_date', $date->toDateString())
                    ->exists()) {
                    continue;
                }

                $items = $standing->items()->get()
                    ->map(fn ($item) => ['service_id' => $item->service_id, 'quantity' => $item->quantity])
                    ->all();

                $label = $customer->name.', '.$this->dayLabel($date, $standing->start_time);

                try {
                    $order = $this->orders->place($tenant, [
                        'items' => $items,
                        'fulfillment' => $standing->fulfillment->value,
                        'delivery_address' => $standing->delivery_address,
                        'location_id' => $standing->location_id,
                        'scheduled_date' => $date->toDateString(),
                        'start_time' => substr($standing->start_time, 0, 5),
                        'customer_name' => $customer->name,
                        'customer_phone' => $customer->contactPhone(),
                        'customer_email' => $customer->email,
                    ], fromPanel: true);

                    $order->forceFill(['club_standing_order_id' => $standing->id])->save();
                    $result['created'][] = $label;
                } catch (ValidationException|ModelNotFoundException|HttpException $exception) {
                    Log::info('pedido fixo pulado', ['standing_order' => $standing->id, 'date' => $date->toDateString(), 'reason' => $exception->getMessage()]);
                    $result['skipped'][] = $label;
                }
            }
        } finally {
            $this->context->set($previous);
        }

        return $result;
    }

    public function generateForMembership(ClubMembership $membership, ?CarbonImmutable $now = null): array
    {
        $result = ['created' => [], 'skipped' => []];
        $tenant = Tenant::query()->find($membership->tenant_id);
        $customer = $membership->customer;

        if (! $tenant || ! $tenant->active || $tenant->sellsProducts() || ! $tenant->usesModule('club')
            || ! $membership->status->covers() || ! $customer) {
            return $result;
        }

        $now = ($now ?? CarbonImmutable::now($tenant->timezone))->setTimezone($tenant->timezone);
        $today = $now->startOfDay();
        $period = $this->clubs->periodFor($membership, $today);
        $until = $today->addDays(max(self::FIXED_DAYS_AHEAD, (int) $tenant->max_advance_days));

        $slots = ClubStandingOrder::query()
            ->withoutGlobalScope('tenant')
            ->where('club_membership_id', $membership->id)
            ->active()
            ->whereNotNull('service_id')
            ->with('service')
            ->get();

        if (! $period || $slots->isEmpty()) {
            return $result;
        }

        $paidPeriods = ClubCharge::query()
            ->withoutGlobalScope('tenant')
            ->where('club_membership_id', $membership->id)
            ->whereNotNull('paid_at')
            ->get(['period_start'])
            ->map(fn (ClubCharge $charge) => $charge->period_start->toDateString())
            ->all();

        $candidates = [];

        foreach ($slots as $slot) {
            $from = $today;

            if ($slot->generated_until && ! CarbonImmutable::parse($slot->generated_until->toDateString())->lessThan($today)) {
                $from = CarbonImmutable::parse($slot->generated_until->toDateString())->addDay();
            }

            for ($date = $from; $date->lessThanOrEqualTo($until); $date = $date->addDay()) {
                if ($date->dayOfWeek !== $slot->weekday->value) {
                    continue;
                }

                if ($date->equalTo($today) && substr($slot->start_time, 0, 5) <= $now->format('H:i')) {
                    continue;
                }

                $candidates[] = ['date' => $date, 'slot' => $slot];
            }
        }

        usort($candidates, fn ($a, $b) => [$a['date']->toDateString(), $a['slot']->start_time] <=> [$b['date']->toDateString(), $b['slot']->start_time]);

        $plan = $membership->plan()->withoutGlobalScope('tenant')->first();
        $covered = $plan ? $plan->services()->withoutGlobalScope('tenant')->pluck('services.id')->all() : [];
        $previous = $this->context->current();
        $this->context->set($tenant);

        try {
            foreach ($candidates as ['date' => $date, 'slot' => $slot]) {
                if (Appointment::withoutGlobalScope('tenant')->withTrashed()
                    ->where('club_standing_order_id', $slot->id)
                    ->whereDate('scheduled_date', $date->toDateString())
                    ->exists()) {
                    continue;
                }

                $label = $customer->name.', '.$this->dayLabel($date, $slot->start_time);

                if (! $slot->service || $slot->service->trashed() || ! $slot->service->active || ! in_array($slot->service_id, $covered, true)) {
                    Log::info('horario fixo pulado', ['standing_order' => $slot->id, 'date' => $date->toDateString(), 'reason' => 'servico fora do clube']);
                    $result['skipped'][] = $label;

                    continue;
                }

                if (! $plan->isUnlimited() && ! $plan->isPackage() && $this->clubs->used($membership, $date) >= $plan->uses_per_cycle) {
                    Log::info('horario fixo pulado', ['standing_order' => $slot->id, 'date' => $date->toDateString(), 'reason' => 'usos do mes esgotados']);

                    continue;
                }

                $paid = $plan->isPackage() ? null : in_array($this->clubs->periodFor($membership, $date)[0]->toDateString(), $paidPeriods, true);

                try {
                    $this->bookFixed($tenant, $slot, $customer, $date, $paid);
                    $result['created'][] = $label;
                } catch (ValidationException|ModelNotFoundException|HttpException|LockTimeoutException $exception) {
                    Log::info('horario fixo pulado', ['standing_order' => $slot->id, 'date' => $date->toDateString(), 'reason' => $exception->getMessage()]);
                    $result['skipped'][] = $label;
                }
            }

            ClubStandingOrder::query()
                ->withoutGlobalScope('tenant')
                ->whereIn('id', $slots->pluck('id'))
                ->update(['generated_until' => $until->toDateString()]);
        } finally {
            $this->context->set($previous);
        }

        return $result;
    }

    protected function bookFixed(Tenant $tenant, ClubStandingOrder $slot, Customer $customer, CarbonImmutable $date, ?bool $paid): Appointment
    {
        $lock = Cache::lock("tenant:{$tenant->id}:booking:{$date->toDateString()}", 10);
        $lock->block(5);

        try {
            $appointment = $this->recurrence->create($tenant, [
                'service_id' => $slot->service_id,
                'location_id' => $tenant->usesLocations() ? $slot->location_id : null,
                'professional_id' => $slot->professional_id,
                'scheduled_date' => $date->toDateString(),
                'start_time' => substr($slot->start_time, 0, 5),
                'occurrences' => 1,
                'customer_name' => $customer->name,
                'customer_phone' => $customer->contactPhone(),
                'customer_email' => $customer->email,
            ])['created'][0];
        } finally {
            $lock->release();
        }

        $appointment->forceFill(['club_standing_order_id' => $slot->id])->save();

        if (! $appointment->club_membership_id) {
            $this->clubs->cover($appointment, anyTime: true);
        }

        $paid ??= $appointment->club_charge_id
            && ClubCharge::query()->withoutGlobalScope('tenant')->whereKey($appointment->club_charge_id)->whereNotNull('paid_at')->exists();

        $appointment->forceFill(['status' => $paid ? AppointmentStatus::Confirmado : AppointmentStatus::Pendente])->save();

        return $appointment;
    }

    public function confirmPaid(ClubCharge $charge): int
    {
        $membership = ClubMembership::query()->withoutGlobalScope('tenant')->with('customer')->find($charge->club_membership_id);

        if (! $membership || $this->sellsProducts($membership->tenant_id)) {
            return 0;
        }

        $confirmed = 0;

        $package = (bool) $membership->plan?->isPackage();

        ($package ? Appointment::query()->withoutGlobalScope('tenant') : $this->fixedAppointments($membership))
            ->where('status', AppointmentStatus::Pendente->value)
            ->when($package, fn ($query) => $query->where('club_charge_id', $charge->id))
            ->when(! $package, fn ($query) => $query
                ->whereDate('scheduled_date', '>=', $charge->period_start->toDateString())
                ->whereDate('scheduled_date', '<=', $charge->period_end->toDateString()))
            ->get()
            ->each(function (Appointment $appointment) use (&$confirmed) {
                $this->appointments->updateStatus($appointment, AppointmentStatus::Confirmado);
                $confirmed++;
            });

        Log::info('horarios fixos confirmados pela mensalidade', ['club_charge' => $charge->id, 'confirmed' => $confirmed]);

        $result = $this->generateForMembership($membership);
        $tenant = Tenant::query()->find($membership->tenant_id);

        if ($tenant && $result['skipped'] !== []) {
            ClubAlert::dispatch($tenant, skipped: $result['skipped']);
        }

        return $confirmed;
    }

    public function releasePending(ClubMembership $membership, CarbonImmutable $from): int
    {
        if ($this->sellsProducts($membership->tenant_id)) {
            return 0;
        }

        $released = 0;

        $this->fixedAppointments($membership)
            ->where('status', AppointmentStatus::Pendente->value)
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->get()
            ->each(function (Appointment $appointment) use (&$released) {
                $appointment->forceFill(['club_standing_order_id' => null])->save();
                $this->appointments->updateStatus($appointment, AppointmentStatus::Cancelado);
                $released++;
            });

        ClubStandingOrder::query()
            ->withoutGlobalScope('tenant')
            ->where('club_membership_id', $membership->id)
            ->update(['generated_until' => null]);

        Log::info('horarios fixos liberados', ['club_membership' => $membership->id, 'released' => $released]);

        return $released;
    }

    protected function fixedAppointments(ClubMembership $membership)
    {
        $slotIds = ClubStandingOrder::query()
            ->withoutGlobalScope('tenant')
            ->withTrashed()
            ->where('club_membership_id', $membership->id)
            ->pluck('id');

        return Appointment::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('club_standing_order_id', $slotIds);
    }

    public function windowsFor(Tenant $tenant): array
    {
        $interval = max(5, (int) $tenant->slot_interval_minutes);
        $windows = [];

        BusinessHour::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->orderBy('opens_at')
            ->get()
            ->each(function (BusinessHour $hour) use (&$windows, $interval) {
                $start = CarbonImmutable::parse($hour->opens_at);
                $end = CarbonImmutable::parse($hour->closes_at);

                for ($slot = $start; $slot->addMinutes($interval)->lte($end); $slot = $slot->addMinutes($interval)) {
                    $windows[(int) ($hour->weekday instanceof Weekday ? $hour->weekday->value : $hour->weekday)][] = $slot->format('H:i');
                }
            });

        return collect($windows)->map(fn ($times) => array_values(array_unique($times)))->all();
    }

    public function format(ClubStandingOrder $standing): array
    {
        if ($standing->service_id) {
            $service = $standing->relationLoaded('service') ? $standing->service : $standing->service()->first();
            $professional = $standing->professional_id ? $standing->professional()->first() : null;

            return [
                'id' => $standing->id,
                'weekday' => $standing->weekday->value,
                'start_time' => substr($standing->start_time, 0, 5),
                'service_id' => $standing->service_id,
                'professional_id' => $standing->professional_id,
                'location_id' => $standing->location_id,
                'active' => $standing->active,
                'label' => self::everyLabel($standing->weekday).', '.substr($standing->start_time, 0, 5),
                'detail' => ($service?->name ?? 'Serviço removido').($professional ? ' · com '.$professional->name : ''),
                'available' => (bool) ($service && $service->active && ! $service->trashed()),
                'items' => [],
            ];
        }

        $items = $standing->relationLoaded('items') ? $standing->items : $standing->items()->with('product')->get();

        return [
            'id' => $standing->id,
            'weekday' => $standing->weekday->value,
            'start_time' => substr($standing->start_time, 0, 5),
            'fulfillment' => $standing->fulfillment->value,
            'delivery_address' => $standing->delivery_address,
            'location_id' => $standing->location_id,
            'active' => $standing->active,
            'label' => self::everyLabel($standing->weekday).', '.substr($standing->start_time, 0, 5)
                .' · '.$standing->fulfillment?->label(),
            'detail' => $items->map(fn ($item) => $item->quantity.'× '.($item->product?->name ?? 'Produto removido'))->implode(', '),
            'items' => $items->map(fn ($item) => [
                'service_id' => $item->service_id,
                'name' => $item->product?->name ?? 'Produto removido',
                'quantity' => $item->quantity,
                'available' => (bool) ($item->product && $item->product->active && ! $item->product->trashed()),
            ])->values()->all(),
        ];
    }

    public static function everyLabel(Weekday $weekday): string
    {
        $name = ClubPlan::DAY_NAMES[$weekday->value];

        return (in_array($weekday, [Weekday::Domingo, Weekday::Sabado], true) ? 'Todo ' : 'Toda ').$name;
    }

    protected function dayLabel(CarbonImmutable $date, string $time): string
    {
        return ClubPlan::DAY_NAMES[$date->dayOfWeek].' '.BrazilianDate::date($date).' às '.substr($time, 0, 5);
    }
}
