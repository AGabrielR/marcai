<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\ReviewAuthor;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Tenant;
use App\Support\FamilyNames;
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
    public const INACTIVE_DAYS = [15, 30, 60, 90];

    public const INACTIVE_MIN = 5;

    public const INACTIVE_MAX = 365;

    public function __construct(protected TenantContext $context) {}

    public function getAll(array $filters = []): Collection
    {
        $today = $this->today();

        $grouped = blank($filters['search'] ?? null) && blank($filters['inactive'] ?? null);

        return Customer::query()
            ->withCount(['appointments as visits_count' => fn ($query) => $this->visits($query, $today)])
            ->withMax(['appointments as last_visit' => fn ($query) => $this->visits($query, $today)], 'scheduled_date')
            ->with('guardian:id,name,phone')
            ->when($grouped, fn ($query) => $query
                ->whereNull('guardian_id')
                ->with(['dependents' => fn ($dependents) => $dependents
                    ->withCount(['appointments as visits_count' => fn ($visits) => $this->visits($visits, $today)])
                    ->orderBy('name')]))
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
        DB::transaction(function () use ($customer) {
            foreach ($customer->dependents()->get() as $dependent) {
                $dependent->delete();
            }

            $customer->delete();
        });

        app(CustomerDeviceService::class)->revokeFor($customer);
    }

    public function family(Customer $customer): Collection
    {
        $holderId = $customer->holderId();

        return Customer::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $customer->tenant_id)
            ->where(fn ($query) => $query->where('id', $holderId)->orWhere('guardian_id', $holderId))
            ->orderByRaw('guardian_id is not null')
            ->orderBy('name')
            ->get();
    }

    public function members(Customer $customer): array
    {
        $family = $this->family($customer);
        $clubs = \App\Models\ClubMembership::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('customer_id', $family->pluck('id'))
            ->covering()
            ->with('plan:id,name')
            ->get()
            ->groupBy('customer_id');

        return $family->map(fn (Customer $member) => [
            'id' => $member->id,
            'name' => $member->name,
            'holder' => ! $member->isDependent(),
            'club' => $clubs->get($member->id)?->first()?->plan?->name,
        ])->values()->all();
    }

    public function holderByPhone(Tenant $tenant, ?string $phone): ?Customer
    {
        $key = Phone::normalize($phone);

        if ($key === null || ! in_array(strlen($key), [10, 11], true)) {
            return null;
        }

        return Customer::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereNull('guardian_id')
            ->where('phone', $key)
            ->first();
    }

    public function merge(Customer $from, Customer $into): Customer
    {
        abort_unless(
            $from->isDependent() && $from->id !== $into->id && $from->holderId() === $into->holderId() && $from->tenant_id === $into->tenant_id,
            422
        );

        return DB::transaction(function () use ($from, $into) {
            $moved = Appointment::query()->withoutGlobalScope('tenant')->where('customer_id', $from->id)->get();

            Appointment::query()->withoutGlobalScope('tenant')->where('customer_id', $from->id)
                ->update(['customer_id' => $into->id, 'customer_name' => $into->name, 'customer_unsure' => false]);
            DB::table('appointment_series')->where('customer_id', $from->id)->update(['customer_id' => $into->id]);
            DB::table('quote_requests')->where('customer_id', $from->id)->update(['customer_id' => $into->id]);
            DB::table('club_memberships')->where('customer_id', $from->id)->update(['customer_id' => $into->id]);

            $aliases = FamilyNames::withAlias($into, $from->name);

            foreach ((array) ($from->aliases ?? []) as $alias) {
                $into->aliases = $aliases;
                $aliases = FamilyNames::withAlias($into, $alias);
            }

            $into->forceFill(['aliases' => $aliases])->save();
            $from->delete();

            $this->recover($moved->pluck('id')->all());

            return $into->refresh();
        });
    }

    public function keepSeparate(Customer $customer): Customer
    {
        $customer->forceFill(['reviewed_at' => now()])->save();

        return $customer;
    }

    public function reassign(Appointment $appointment, ?int $customerId): Appointment
    {
        $current = $appointment->customer_id
            ? Customer::query()->withoutGlobalScope('tenant')->find($appointment->customer_id)
            : null;

        abort_unless($current, 404);

        return DB::transaction(function () use ($appointment, $current, $customerId) {
            if ($customerId === null) {
                $target = Customer::create([
                    'tenant_id' => $current->tenant_id,
                    'guardian_id' => $current->holderId(),
                    'name' => $appointment->customer_name,
                    'reviewed_at' => now(),
                ]);
            } else {
                $target = $this->family($current)->firstWhere('id', $customerId);
                abort_unless($target, 404);
                $target->forceFill(['aliases' => FamilyNames::withAlias($target, $appointment->customer_name)])->save();
            }

            $appointment->forceFill([
                'customer_id' => $target->id,
                'customer_name' => $target->name,
                'customer_unsure' => false,
            ])->save();

            $this->recover([$appointment->id]);

            return $appointment->refresh();
        });
    }

    protected function recover(array $appointmentIds): void
    {
        $clubs = app(ClubService::class);

        Appointment::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('id', $appointmentIds)
            ->blocking()
            ->whereNull('paid_at')
            ->get()
            ->each(function (Appointment $appointment) use ($clubs) {
                $clubs->releaseFor($appointment);
                $clubs->cover($appointment);
            });
    }

    public function resolve(Tenant $tenant, ?string $phone, ?string $name, ?string $email = null): ?Customer
    {
        return $this->resolveDetailed($tenant, $phone, $name, $email)['customer'];
    }

    public function resolveDetailed(Tenant $tenant, ?string $phone, ?string $name, ?string $email = null): array
    {
        $key = Phone::normalize($phone);

        if ($key === null || ! in_array(strlen($key), [10, 11], true)) {
            return ['customer' => null, 'unsure' => false];
        }

        $customer = $this->findByPhone($tenant, $key);

        if ($customer === null) {
            try {
                return ['customer' => Customer::create([
                    'tenant_id' => $tenant->id,
                    'phone' => $key,
                    'name' => $name,
                    'reviewed_at' => now(),
                    'email' => filled($email) ? $email : null,
                ]), 'unsure' => false];
            } catch (UniqueConstraintViolationException) {
                $customer = $this->findByPhone($tenant, $key);
            }
        }

        if ($customer->trashed()) {
            $customer->restore();
            $customer->update([
                'name' => $name,
                'aliases' => null,
                'email' => filled($email) ? $email : null,
                'notes' => null,
            ]);

            return ['customer' => $customer, 'unsure' => false];
        }

        if (blank($customer->email) && filled($email)) {
            $customer->update(['email' => $email]);
        }

        if ($tenant->sellsProducts()) {
            return ['customer' => $customer, 'unsure' => false];
        }

        $found = FamilyNames::match($this->family($customer), $name);

        if ($found['customer'] === null) {
            return ['customer' => Customer::create([
                'tenant_id' => $tenant->id,
                'guardian_id' => $customer->id,
                'name' => trim((string) $name),
            ]), 'unsure' => false];
        }

        if ($found['learn']) {
            $found['customer']->forceFill(['aliases' => FamilyNames::withAlias($found['customer'], $name)])->save();
        }

        return ['customer' => $found['customer'], 'unsure' => $found['unsure']];
    }

    public function anonymizeHistory(array $customerIds): int
    {
        if ($customerIds === []) {
            return 0;
        }

        $appointmentIds = DB::table('appointments')->whereIn('customer_id', $customerIds)->pluck('id');

        foreach ($appointmentIds->chunk(500) as $ids) {
            $proofs = DB::table('appointments')->whereIn('id', $ids)->whereNotNull('deposit_proof_path');
            Storage::disk(DepositService::DISK)->delete((clone $proofs)->pluck('deposit_proof_path')->all());
            $proofs->update(['deposit_proof_path' => null, 'deposit_proof_mime' => null]);
        }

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
