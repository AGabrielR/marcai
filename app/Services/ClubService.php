<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\ClubMembershipStatus;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\ClubCharge;
use App\Models\ClubMembership;
use App\Models\ClubPlan;
use App\Models\Customer;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use App\Support\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClubService
{
    public const GRACE_DAYS = 5;

    public const UNPAID_REASON = 'Mensalidade sem pagamento registrado em 5 dias';

    public function getAll(): Collection
    {
        return ClubPlan::query()
            ->with('services:id,name')
            ->withCount(['memberships as members_count' => fn ($query) => $query->open()])
            ->ordered()
            ->get();
    }

    public function getActive(): Collection
    {
        return ClubPlan::query()->active()->with('services:id,name')->ordered()->get();
    }

    public function findOrFail(int $id): ClubPlan
    {
        return ClubPlan::query()->findOrFail($id);
    }

    public function create(array $data): ClubPlan
    {
        $serviceIds = $this->pullServiceIds($data);

        return DB::transaction(function () use ($data, $serviceIds) {
            $plan = ClubPlan::create($data);
            $plan->services()->sync($serviceIds);

            return $plan->load('services');
        });
    }

    public function update(ClubPlan $plan, array $data): ClubPlan
    {
        $serviceIds = array_key_exists('service_ids', $data) ? $this->pullServiceIds($data) : null;
        $before = $this->scheduleOf($plan);

        DB::transaction(function () use ($plan, $data, $serviceIds) {
            $plan->update($data);

            if ($serviceIds !== null) {
                $plan->services()->sync($serviceIds);
            }
        });

        $plan->refresh();

        if ($before !== $this->scheduleOf($plan)) {
            $this->recoverPlan($plan);
        }

        return $plan->load('services');
    }

    protected function scheduleOf(ClubPlan $plan): array
    {
        $weekdays = $plan->weekdays === null ? null : array_map('intval', $plan->weekdays);

        if ($weekdays !== null) {
            sort($weekdays);
        }

        return [$weekdays, $plan->startsAt(), $plan->endsAt()];
    }

    protected function recoverPlan(ClubPlan $plan): void
    {
        $tenant = Tenant::query()->findOrFail($plan->tenant_id);
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        $plan->memberships()->covering()->with('customer')->get()->each(function (ClubMembership $membership) use ($today) {
            $this->releaseUpcoming($membership, $today);

            if ($membership->customer) {
                $this->coverUpcoming($membership->customer, $today);
            }
        });
    }

    public function delete(ClubPlan $plan): void
    {
        if ($plan->memberships()->open()->exists()) {
            throw ValidationException::withMessages([
                'plan' => 'Este clube ainda tem membros. Cancele as assinaturas antes de remover, ou só desative o clube.',
            ]);
        }

        $plan->delete();
    }

    public function toggleActive(ClubPlan $plan): ClubPlan
    {
        $plan->update(['active' => ! $plan->active]);

        return $plan->refresh();
    }

    protected function pullServiceIds(array &$data): array
    {
        $ids = array_map('intval', $data['service_ids'] ?? []);
        unset($data['service_ids']);

        return \App\Models\Service::query()->whereIn('id', $ids)->pluck('id')->all();
    }

    public function periodFor(ClubMembership $membership, CarbonImmutable|string $date): ?array
    {
        $start = CarbonImmutable::parse($membership->started_on->toDateString());
        $day = CarbonImmutable::parse(is_string($date) ? $date : $date->toDateString());

        if ($day->lessThan($start)) {
            return null;
        }

        $months = (int) floor(abs($start->diffInMonths($day)));

        while ($start->addMonthsNoOverflow($months)->greaterThan($day)) {
            $months--;
        }

        while ($start->addMonthsNoOverflow($months + 1)->lessThanOrEqualTo($day)) {
            $months++;
        }

        return [
            $start->addMonthsNoOverflow($months),
            $start->addMonthsNoOverflow($months + 1)->subDay(),
        ];
    }

    public function used(ClubMembership $membership, CarbonImmutable|string $date, ?int $exceptAppointmentId = null): int
    {
        $period = $this->periodFor($membership, $date);

        if (! $period) {
            return 0;
        }

        return Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('club_membership_id', $membership->id)
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->whereDate('scheduled_date', '>=', $period[0]->toDateString())
            ->whereDate('scheduled_date', '<=', $period[1]->toDateString())
            ->when($exceptAppointmentId, fn ($query) => $query->whereKeyNot($exceptAppointmentId))
            ->count();
    }

    public function cover(Appointment $appointment, bool $anyTime = false): ?ClubMembership
    {
        if (! $appointment->customer_id || ! $appointment->service_id || $appointment->status === AppointmentStatus::Cancelado) {
            return null;
        }

        $tenant = Tenant::query()->find($appointment->tenant_id);

        if (! $tenant || $tenant->sellsProducts()) {
            return null;
        }

        $date = CarbonImmutable::parse($appointment->scheduled_date->toDateString());

        $memberships = ClubMembership::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $appointment->tenant_id)
            ->where('customer_id', $appointment->customer_id)
            ->covering()
            ->whereDate('started_on', '<=', $date->toDateString())
            ->whereHas('plan', fn ($query) => $query->whereHas(
                'services',
                fn ($services) => $services->withoutGlobalScope('tenant')->where('services.id', $appointment->service_id)
            ))
            ->with('plan')
            ->orderBy('started_on')
            ->lockForUpdate()
            ->get();

        foreach ($memberships as $membership) {
            $plan = $membership->plan;

            if (! $anyTime && ! $plan->allows($date, $appointment->start_time, $appointment->end_time)) {
                continue;
            }

            if ($plan->isUnlimited() || $this->used($membership, $date, $appointment->id) < $plan->uses_per_cycle) {
                $appointment->forceFill(array_merge(
                    ['club_membership_id' => $membership->id],
                    $appointment->promotion_id ? [
                        'price' => round((float) $appointment->price + (float) $appointment->discount, 2),
                        'promotion_id' => null,
                        'discount' => null,
                    ] : []
                ))->save();

                return $membership;
            }
        }

        if ($appointment->club_membership_id) {
            $appointment->forceFill(['club_membership_id' => null])->save();
        }

        return null;
    }

    public function reapply(Appointment $appointment): ?ClubMembership
    {
        if (! $appointment->club_membership_id) {
            return null;
        }

        $appointment->forceFill(['club_membership_id' => null])->save();

        return $this->cover($appointment);
    }

    public function setCoverage(Appointment $appointment, bool $covered): Appointment
    {
        if (! $covered) {
            $appointment->forceFill(['club_membership_id' => null])->save();

            return $appointment->refresh();
        }

        if (! $this->cover($appointment, anyTime: true)) {
            throw ValidationException::withMessages([
                'club' => 'Nenhum clube deste cliente cobre este atendimento agora: sem plano com este serviço, assinatura parada ou usos do mês esgotados.',
            ]);
        }

        return $appointment->refresh();
    }

    public function coverUpcoming(Customer $customer, ?CarbonImmutable $from = null): int
    {
        $tenant = Tenant::query()->find($customer->tenant_id);
        $from ??= CarbonImmutable::now($tenant?->timezone ?? config('app.timezone'))->startOfDay();

        $covered = 0;

        Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('customer_id', $customer->id)
            ->whereNull('club_membership_id')
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->get()
            ->each(function (Appointment $appointment) use (&$covered) {
                if ($this->cover($appointment)) {
                    $covered++;
                }
            });

        return $covered;
    }

    protected function releaseUpcoming(ClubMembership $membership, CarbonImmutable $from): int
    {
        return Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('club_membership_id', $membership->id)
            ->whereDate('scheduled_date', '>=', $from->toDateString())
            ->update(['club_membership_id' => null]);
    }

    public function enroll(Customer $customer, ClubPlan $plan, array $data = []): ClubMembership
    {
        $tenant = Tenant::query()->findOrFail($customer->tenant_id);
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        if (ClubMembership::query()->where('customer_id', $customer->id)->where('club_plan_id', $plan->id)->open()->exists()) {
            throw ValidationException::withMessages([
                'club_plan_id' => 'Este cliente já está neste clube.',
            ]);
        }

        $membership = DB::transaction(function () use ($customer, $plan, $data, $today) {
            $membership = ClubMembership::create([
                'tenant_id' => $customer->tenant_id,
                'customer_id' => $customer->id,
                'club_plan_id' => $plan->id,
                'status' => ClubMembershipStatus::Ativa,
                'price' => $data['price'] ?? $plan->price,
                'started_on' => $data['started_on'] ?? $today->toDateString(),
            ]);

            $this->ensureChargeFor($membership, $today);

            return $membership;
        });

        $this->coverUpcoming($customer, CarbonImmutable::parse($membership->started_on->toDateString()));

        return $membership->refresh();
    }

    public function updateMembership(ClubMembership $membership, array $data): ClubMembership
    {
        $tenant = Tenant::query()->findOrFail($membership->tenant_id);
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();
        $planChanged = isset($data['club_plan_id']) && (int) $data['club_plan_id'] !== $membership->club_plan_id;

        if ($planChanged && ClubMembership::query()
            ->where('customer_id', $membership->customer_id)
            ->where('club_plan_id', $data['club_plan_id'])
            ->whereKeyNot($membership->id)
            ->open()
            ->exists()) {
            throw ValidationException::withMessages([
                'club_plan_id' => 'Este cliente já está nesse clube.',
            ]);
        }

        DB::transaction(function () use ($membership, $data, $planChanged) {
            $membership->update(array_filter([
                'club_plan_id' => $planChanged ? (int) $data['club_plan_id'] : null,
                'price' => $data['price'] ?? null,
            ], fn ($value) => $value !== null));

            if (isset($data['price'])) {
                $membership->charges()->unpaid()->update(['amount' => $data['price']]);
            }
        });

        if ($planChanged && $membership->status->covers() && $membership->customer) {
            $this->releaseUpcoming($membership, $today);
            $this->coverUpcoming($membership->customer, $today);
        }

        return $membership->refresh();
    }

    public function changeStatus(ClubMembership $membership, ClubMembershipStatus $status, ?string $reason = null): ClubMembership
    {
        $tenant = Tenant::query()->findOrFail($membership->tenant_id);
        $today = CarbonImmutable::now($tenant->timezone)->startOfDay();

        $membership->update([
            'status' => $status,
            'cancelled_at' => $status === ClubMembershipStatus::Cancelada ? now() : null,
            'cancellation_reason' => $status === ClubMembershipStatus::Cancelada ? $reason : null,
        ]);

        if ($status->covers()) {
            $this->ensureChargeFor($membership, $today);
            $this->coverUpcoming($membership->customer, $today);
        } else {
            $this->releaseUpcoming($membership, $today);
        }

        return $membership->refresh();
    }

    public function ensureChargeFor(ClubMembership $membership, CarbonImmutable $today): ?ClubCharge
    {
        if (! $membership->status->covers()) {
            return null;
        }

        $period = $this->periodFor($membership, $today);

        if (! $period) {
            return null;
        }

        $existing = ClubCharge::query()
            ->withoutGlobalScope('tenant')
            ->withTrashed()
            ->where('club_membership_id', $membership->id)
            ->whereDate('period_start', $period[0]->toDateString())
            ->first();

        if ($existing) {
            return $existing;
        }

        return ClubCharge::create([
            'tenant_id' => $membership->tenant_id,
            'club_membership_id' => $membership->id,
            'period_start' => $period[0]->toDateString(),
            'period_end' => $period[1]->toDateString(),
            'amount' => $membership->price,
        ]);
    }

    public function generateCharges(?callable $onCreated = null): int
    {
        $created = 0;

        ClubMembership::query()
            ->withoutGlobalScope('tenant')
            ->covering()
            ->with(['tenant', 'customer'])
            ->get()
            ->each(function (ClubMembership $membership) use (&$created, $onCreated) {
                $today = CarbonImmutable::now($membership->tenant?->timezone ?? config('app.timezone'))->startOfDay();
                $charge = $this->ensureChargeFor($membership, $today);

                if ($charge && $charge->wasRecentlyCreated) {
                    $onCreated && $onCreated($membership);
                    $created++;
                }
            });

        return $created;
    }

    public function daily(): array
    {
        $digest = [];

        $note = function (ClubMembership $membership, string $list) use (&$digest) {
            $digest[$membership->tenant_id] ??= ['tenant' => $membership->tenant, 'cancelled' => [], 'ending' => [], 'created' => []];
            $digest[$membership->tenant_id][$list][] = $membership->customer?->name ?? 'Cliente removido';
        };

        $this->cancelOverdue(
            onCancelled: fn (ClubMembership $membership) => $note($membership, 'cancelled'),
            onEnding: fn (ClubMembership $membership) => $note($membership, 'ending'),
        );
        $this->generateCharges(onCreated: fn (ClubMembership $membership) => $note($membership, 'created'));

        return array_values($digest);
    }

    public function cancelOverdue(?callable $onCancelled = null, ?callable $onEnding = null): int
    {
        $cancelled = 0;

        ClubCharge::query()
            ->withoutGlobalScope('tenant')
            ->unpaid()
            ->whereHas('membership', fn ($query) => $query->withoutGlobalScope('tenant')->covering())
            ->with(['membership' => fn ($query) => $query->withoutGlobalScope('tenant')->with(['tenant', 'customer'])])
            ->get()
            ->each(function (ClubCharge $charge) use (&$cancelled, $onCancelled, $onEnding) {
                $membership = $charge->membership;
                $today = CarbonImmutable::now($membership->tenant?->timezone ?? config('app.timezone'))->startOfDay();
                $deadline = CarbonImmutable::parse($charge->period_start->toDateString())->addDays(self::GRACE_DAYS);

                if (! $membership->status->covers()) {
                    return;
                }

                if ($today->equalTo($deadline)) {
                    $onEnding && $onEnding($membership);

                    return;
                }

                if ($today->lessThan($deadline)) {
                    return;
                }

                $this->changeStatus($membership, ClubMembershipStatus::Cancelada, self::UNPAID_REASON);
                $onCancelled && $onCancelled($membership);
                $cancelled++;
            });

        return $cancelled;
    }

    public function findChargeOrFail(int $id): ClubCharge
    {
        return ClubCharge::query()->findOrFail($id);
    }

    public function findMembershipOrFail(int $id): ClubMembership
    {
        return ClubMembership::query()->findOrFail($id);
    }

    public function confirmCharge(ClubCharge $charge, ?PaymentMethod $method = null): ClubCharge
    {
        $charge->update(['paid_at' => now(), 'payment_method' => $method]);

        return $charge->refresh();
    }

    public function undoCharge(ClubCharge $charge): ClubCharge
    {
        $charge->update(['paid_at' => null, 'payment_method' => null]);

        return $charge->refresh();
    }

    public function markCharged(ClubCharge $charge): ClubCharge
    {
        $charge->update(['charged_at' => now()]);

        return $charge->refresh();
    }

    public function memberships(?Tenant $tenant = null): Collection
    {
        $recent = now()->subDays(30);

        return ClubMembership::query()
            ->where(fn ($query) => $query->open()->orWhere('cancelled_at', '>=', $recent))
            ->with(['customer', 'plan'])
            ->orderBy('status')
            ->latest('started_on')
            ->get();
    }

    public function charges(Tenant $tenant): array
    {
        $monthStart = CarbonImmutable::now($tenant->timezone)->startOfMonth();

        $unpaid = ClubCharge::query()
            ->unpaid()
            ->with(['membership.customer', 'membership.plan'])
            ->orderBy('period_start')
            ->get();

        $paid = ClubCharge::query()
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $monthStart->utc())
            ->with(['membership.customer', 'membership.plan'])
            ->latest('paid_at')
            ->get();

        return [
            'unpaid' => $unpaid->map(fn (ClubCharge $charge) => $this->formatCharge($charge))->values()->all(),
            'paid' => $paid->map(fn (ClubCharge $charge) => $this->formatCharge($charge))->values()->all(),
            'totals' => [
                'unpaid' => round((float) $unpaid->sum('amount'), 2),
                'paid_this_month' => round((float) $paid->sum('amount'), 2),
                'monthly' => round((float) ClubMembership::query()->covering()->sum('price'), 2),
                'members' => ClubMembership::query()->covering()->count(),
            ],
        ];
    }

    public function paidBetween(Tenant $tenant, string $from, string $to): float
    {
        return round((float) $this->paidRows($tenant, $from, $to)->sum('amount'), 2);
    }

    public function paidByDay(Tenant $tenant, string $from, string $to): Collection
    {
        return $this->paidRows($tenant, $from, $to)
            ->groupBy(fn (ClubCharge $charge) => $charge->paid_at->setTimezone($tenant->timezone)->toDateString())
            ->map(fn (Collection $rows) => round((float) $rows->sum('amount'), 2));
    }

    public function expectedBetween(Tenant $tenant, string $from, string $to): float
    {
        return round((float) ClubCharge::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereDate('period_start', '>=', $from)
            ->whereDate('period_start', '<=', $to)
            ->sum('amount'), 2);
    }

    protected function paidRows(Tenant $tenant, string $from, string $to): Collection
    {
        $start = CarbonImmutable::parse($from, $tenant->timezone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, $tenant->timezone)->endOfDay()->utc();

        return ClubCharge::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end])
            ->get(['id', 'amount', 'paid_at']);
    }

    public function publicPlans(Tenant $tenant): array
    {
        if ($tenant->sellsProducts()) {
            return [];
        }

        return ClubPlan::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->with(['services' => fn ($query) => $query->withoutGlobalScope('tenant')->select('services.id')])
            ->ordered()
            ->get()
            ->filter(fn (ClubPlan $plan) => $plan->services->isNotEmpty())
            ->map(fn (ClubPlan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'price' => (float) $plan->price,
                'uses_label' => $plan->usesLabel(),
                'schedule_label' => $plan->scheduleLabel(),
                'service_ids' => $plan->services->pluck('id')->values()->all(),
                'join_url' => WhatsAppMessage::clubInterestLink($tenant, $plan->name),
            ])
            ->values()
            ->all();
    }

    public function forCustomer(Customer $customer): array
    {
        return ClubMembership::query()
            ->where('customer_id', $customer->id)
            ->open()
            ->with('plan')
            ->get()
            ->map(fn (ClubMembership $membership) => $this->formatMembership($membership))
            ->values()
            ->all();
    }

    public function formatPlan(ClubPlan $plan): array
    {
        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'description' => $plan->description,
            'price' => (float) $plan->price,
            'uses_per_cycle' => $plan->uses_per_cycle,
            'uses_label' => $plan->usesLabel(),
            'weekdays' => $plan->weekdays === null ? null : array_map('intval', $plan->weekdays),
            'starts_at' => $plan->startsAt(),
            'ends_at' => $plan->endsAt(),
            'schedule_label' => $plan->scheduleLabel(),
            'active' => $plan->active,
            'members_count' => $plan->members_count ?? null,
            'services' => $plan->relationLoaded('services')
                ? $plan->services->map(fn ($service) => ['id' => $service->id, 'name' => $service->name])->values()->all()
                : [],
        ];
    }

    public function formatMembership(ClubMembership $membership): array
    {
        $tenant = Tenant::query()->find($membership->tenant_id);
        $today = CarbonImmutable::now($tenant?->timezone ?? config('app.timezone'))->startOfDay();
        $period = $this->periodFor($membership, $today);
        $plan = $membership->plan;

        return [
            'id' => $membership->id,
            'customer' => $membership->customer ? [
                'id' => $membership->customer->id,
                'name' => $membership->customer->name,
                'phone' => \App\Support\Phone::format($membership->customer->phone),
            ] : null,
            'plan' => $plan ? ['id' => $plan->id, 'name' => $plan->name, 'uses_per_cycle' => $plan->uses_per_cycle, 'schedule_label' => $plan->scheduleLabel()] : null,
            'status' => [
                'value' => $membership->status->value,
                'label' => $membership->status->label(),
                'color' => $membership->status->color(),
            ],
            'price' => (float) $membership->price,
            'plan_id' => $membership->club_plan_id,
            'started_on' => BrazilianDate::date($membership->started_on),
            'used' => $period ? $this->used($membership, $today) : 0,
            'period' => $period ? BrazilianDate::date($period[0]).' a '.BrazilianDate::date($period[1]) : null,
            'renews_on' => $period ? BrazilianDate::date($period[1]->addDay()) : BrazilianDate::date($membership->started_on),
            'cancelled_at' => BrazilianDate::date($membership->cancelled_at),
            'cancellation_reason' => $membership->cancellation_reason,
        ];
    }

    public function formatCharge(ClubCharge $charge): array
    {
        $membership = $charge->membership;

        return [
            'id' => $charge->id,
            'amount' => (float) $charge->amount,
            'period' => BrazilianDate::date($charge->period_start).' a '.BrazilianDate::date($charge->period_end),
            'paid_at' => BrazilianDate::dateTime($charge->paid_at),
            'charged_at' => BrazilianDate::dateTime($charge->charged_at),
            'payment_method' => $charge->payment_method ? [
                'value' => $charge->payment_method->value,
                'label' => $charge->payment_method->label(),
            ] : null,
            'customer' => $membership?->customer ? [
                'id' => $membership->customer->id,
                'name' => $membership->customer->name,
            ] : null,
            'plan' => $membership?->plan?->name,
            'membership_status' => $membership?->status?->value,
            'whatsapp_url' => WhatsAppMessage::clubChargeLink($charge),
        ];
    }
}
