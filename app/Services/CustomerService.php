<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\ReviewAuthor;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Tenant;
use App\Support\Phone;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CustomerService
{
    public const INACTIVE_DAYS = [30, 60, 90];

    public function __construct(protected TenantContext $context) {}

    public function getAll(array $filters = []): Collection
    {
        $today = $this->today();

        return Customer::query()
            ->withCount(['appointments as visits_count' => fn ($query) => $this->visits($query, $today)])
            ->withMax(['appointments as last_visit' => fn ($query) => $this->visits($query, $today)], 'scheduled_date')
            ->when($filters['search'] ?? null, fn ($query, $search) => $this->search($query, $search))
            ->when($filters['inactive'] ?? null, fn ($query, $days) => $this->inactiveFor($query, (int) $days, $today))
            ->orderByDesc('last_visit')
            ->orderBy('name')
            ->get();
    }

    public function findOrFail(int $id): Customer
    {
        return Customer::findOrFail($id);
    }

    public function create(array $data): Customer
    {
        return Customer::create($data);
    }

    public function update(Customer $customer, array $data): Customer
    {
        $customer->update($data);

        return $customer->refresh();
    }

    public function delete(Customer $customer): void
    {
        $customer->delete();
        app(CustomerDeviceService::class)->revokeFor($customer);
    }

    public function resolve(Tenant $tenant, ?string $phone, ?string $name, ?string $email = null): ?Customer
    {
        $key = Phone::normalize($phone);

        if ($key === null || ! in_array(strlen($key), [10, 11], true)) {
            return null;
        }

        $customer = $this->findByPhone($tenant, $key);

        if ($customer === null) {
            try {
                return Customer::create([
                    'tenant_id' => $tenant->id,
                    'phone' => $key,
                    'name' => $name,
                    'email' => filled($email) ? $email : null,
                ]);
            } catch (UniqueConstraintViolationException) {
                $customer = $this->findByPhone($tenant, $key);
            }
        }

        if ($customer->trashed()) {
            $customer->restore();
            $customer->update([
                'name' => $name,
                'email' => filled($email) ? $email : null,
                'notes' => null,
            ]);

            return $customer;
        }

        if (blank($customer->email) && filled($email)) {
            $customer->update(['email' => $email]);
        }

        return $customer;
    }

    public function anonymizeHistory(array $customerIds): int
    {
        if ($customerIds === []) {
            return 0;
        }

        $appointmentIds = DB::table('appointments')->whereIn('customer_id', $customerIds)->pluck('id');

        $changed = DB::table('appointments')->whereIn('customer_id', $customerIds)->update([
            'customer_name' => Customer::REMOVED_NAME,
            'customer_phone' => Customer::REMOVED_PHONE,
            'customer_email' => null,
            'delivery_address' => null,
            'notes' => null,
        ]);

        DB::table('appointment_series')->whereIn('customer_id', $customerIds)->update([
            'customer_name' => Customer::REMOVED_NAME,
            'customer_phone' => Customer::REMOVED_PHONE,
            'customer_email' => null,
            'notes' => null,
        ]);

        $quoteIds = DB::table('quote_requests')->whereIn('customer_id', $customerIds)->pluck('id');

        DB::table('quote_requests')->whereIn('id', $quoteIds)->update([
            'customer_name' => Customer::REMOVED_NAME,
            'customer_phone' => Customer::REMOVED_PHONE,
            'description' => Customer::REMOVED_NAME,
            'details' => null,
            'reply' => null,
            'draft_note' => null,
            'draft_feedback' => null,
        ]);

        foreach ($quoteIds->chunk(500) as $ids) {
            $files = DB::table('quote_attachments')->whereIn('quote_request_id', $ids);
            Storage::disk(QuoteService::DISK)->delete((clone $files)->pluck('path')->all());
            $files->delete();
        }

        foreach ($appointmentIds->chunk(500) as $ids) {
            DB::table('reviews')
                ->whereIn('appointment_id', $ids)
                ->where('author', ReviewAuthor::Cliente->value)
                ->update(['author_name' => null]);
        }

        return $changed;
    }

    public function summary(Customer $customer): array
    {
        $today = $this->today();
        $appointments = Appointment::query()->where('customer_id', $customer->id);

        $visits = fn () => $this->visits((clone $appointments), $today);

        return [
            'visits' => $visits()->count(),
            'first_visit' => $visits()->min('scheduled_date'),
            'last_visit' => $visits()->max('scheduled_date'),
            'spent' => round((float) (clone $appointments)->where('status', AppointmentStatus::Concluido->value)->sum(DB::raw(Appointment::DUE_SQL))
                + (float) \App\Models\ClubCharge::query()
                    ->whereNotNull('paid_at')
                    ->whereHas('membership', fn ($query) => $query->where('customer_id', $customer->id))
                    ->sum('amount'), 2),
            'cancellations' => (clone $appointments)->where('status', AppointmentStatus::Cancelado->value)->count(),
            'upcoming' => (clone $appointments)->blocking()->whereDate('scheduled_date', '>', $today)->count(),
        ];
    }

    public function history(Customer $customer): Collection
    {
        return Appointment::query()
            ->where('customer_id', $customer->id)
            ->with(['service', 'location', 'professional', 'items', 'clubMembership.plan'])
            ->orderByDesc('scheduled_date')
            ->orderByDesc('start_time')
            ->get();
    }

    protected function findByPhone(Tenant $tenant, string $phone): ?Customer
    {
        return Customer::query()
            ->withoutGlobalScope('tenant')
            ->withTrashed()
            ->where('tenant_id', $tenant->id)
            ->where('phone', $phone)
            ->first();
    }

    protected function visits($query, string $today)
    {
        return $query->blocking()->whereDate('scheduled_date', '<=', $today);
    }

    protected function search(Builder $query, string $search): Builder
    {
        $search = trim($search);
        $digits = Phone::digits($search);
        $looksLikePhone = $digits !== null && ! preg_match('/[a-zA-Z@]/', $search);

        return $query->where(function (Builder $inner) use ($search, $digits, $looksLikePhone) {
            $inner->where('name', 'like', "%{$search}%");

            if (! $looksLikePhone) {
                $inner->orWhere('email', 'like', "%{$search}%");

                return;
            }

            $inner->orWhere('phone', 'like', "%{$digits}%");

            $normalized = Phone::normalize($search);

            if ($normalized !== $digits) {
                $inner->orWhere('phone', 'like', "%{$normalized}%");
            }
        });
    }

    protected function inactiveFor(Builder $query, int $days, string $today): Builder
    {
        $cutoff = CarbonImmutable::parse($today)->subDays($days)->toDateString();

        return $query
            ->whereHas('appointments', fn ($appointments) => $appointments->blocking())
            ->whereDoesntHave('appointments', fn ($appointments) => $appointments
                ->blocking()
                ->whereDate('scheduled_date', '>=', $cutoff));
    }

    protected function today(): string
    {
        return now($this->context->currentOrFail()->timezone)->toDateString();
    }
}
