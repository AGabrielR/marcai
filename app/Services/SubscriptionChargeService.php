<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class SubscriptionChargeService
{
    public const DUE_DAY = 10;

    public const SINCE = '2026-10';

    public const NOTICE_HOUR = 8;

    public function __construct(protected ReferralService $referrals) {}

    public function getAll(): Collection
    {
        return SubscriptionCharge::query()->with(['tenant', 'subscription'])->orderByDesc('period')->get();
    }

    public function findOrFail(int $id): SubscriptionCharge
    {
        return SubscriptionCharge::query()->with(['tenant', 'subscription.plan'])->findOrFail($id);
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone'));
    }

    public function freeUntil(Subscription $subscription): ?CarbonImmutable
    {
        if ($subscription->trial_ends_on) {
            return CarbonImmutable::parse($subscription->trial_ends_on->toDateString(), config('app.timezone'));
        }

        if ($subscription->status === SubscriptionStatus::Teste) {
            return $this->start($subscription)->addMonthNoOverflow();
        }

        return null;
    }

    protected function start(Subscription $subscription): CarbonImmutable
    {
        return CarbonImmutable::parse(($subscription->started_on ?? now())->toDateString(), config('app.timezone'));
    }

    public function dueOn(Subscription $subscription, CarbonImmutable $month): ?CarbonImmutable
    {
        $due = $month->startOfMonth()->day(self::DUE_DAY)->startOfDay();
        $free = $this->freeUntil($subscription);

        if ($free) {
            return $free->lessThanOrEqualTo($due) ? $due : null;
        }

        $start = $this->start($subscription)->startOfDay();

        if ($start->greaterThan($month->endOfMonth())) {
            return null;
        }

        return $start->greaterThan($due) ? $start : $due;
    }

    public function firstMonth(Subscription $subscription): CarbonImmutable
    {
        $month = $this->start($subscription)->startOfMonth();

        for ($i = 0; $i < 4; $i++) {
            if ($this->dueOn($subscription, $month)) {
                return $month;
            }

            $month = $month->addMonthNoOverflow();
        }

        return $month;
    }

    public function owes(Subscription $subscription, CarbonImmutable $month): ?CarbonImmutable
    {
        if ($subscription->status === SubscriptionStatus::Cancelada || $month->format('Y-m') < self::SINCE) {
            return null;
        }

        $due = $this->dueOn($subscription, $month);

        if (! $due) {
            return null;
        }

        if (($subscription->cycle ?? BillingCycle::Mensal) === BillingCycle::Anual) {
            $months = (int) $this->firstMonth($subscription)->diffInMonths($month->startOfMonth(), true);

            if ($months % 12 !== 0) {
                return null;
            }
        }

        return $due;
    }

    public function amountFor(Subscription $subscription): float
    {
        $cycle = $subscription->cycle ?? BillingCycle::Mensal;
        $monthly = $subscription->tenant ? $this->referrals->priceAfterDiscount($subscription->tenant) : (float) $subscription->price;

        return $cycle->charge($monthly);
    }

    public function generate(CarbonImmutable $month): Collection
    {
        $period = $month->format('Y-m');

        if ($period < self::SINCE) {
            return collect();
        }

        return Subscription::query()
            ->with(['tenant'])
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->get()
            ->map(function (Subscription $subscription) use ($month, $period) {
                $charge = SubscriptionCharge::query()->where('subscription_id', $subscription->id)->where('period', $period)->first();

                if ($charge?->paid_at) {
                    return $charge;
                }

                $due = $this->owes($subscription, $month);

                if (! $due) {
                    if ($charge && $subscription->status !== SubscriptionStatus::Cancelada) {
                        $charge->forceDelete();
                    }

                    return $subscription->status === SubscriptionStatus::Cancelada ? $charge : null;
                }

                $amount = $this->amountFor($subscription);
                $referral = $charge?->referral_tenant_id ?? $this->referrals->nextFreeMonth($subscription);

                if ($referral) {
                    $amount = max(0.0, round($amount - (float) $subscription->price, 2));
                }

                $saved = SubscriptionCharge::query()->updateOrCreate(
                    ['subscription_id' => $subscription->id, 'period' => $period],
                    [
                        'tenant_id' => $subscription->tenant_id,
                        'cycle' => ($subscription->cycle ?? BillingCycle::Mensal)->value,
                        'amount' => $amount,
                        'referral_tenant_id' => $referral,
                        'due_on' => $due->toDateString(),
                        ...($referral && $amount <= 0 ? ['paid_at' => now(), 'paid_via' => 'indicacao'] : []),
                    ],
                );

                if ($saved->paid_at && $subscription->status === SubscriptionStatus::Teste) {
                    $subscription->update(['status' => SubscriptionStatus::Ativa]);
                }

                return $saved;
            })
            ->filter()
            ->values();
    }

    public function generateCurrent(): Collection
    {
        return $this->generate($this->today()->startOfMonth());
    }

    public function pendingFor(Subscription $subscription): ?SubscriptionCharge
    {
        return $subscription->charges()->unpaid()->orderBy('period')->first();
    }

    public function markPaid(SubscriptionCharge $charge, User $admin): SubscriptionCharge
    {
        if (! $charge->paid_at) {
            $charge->update(['paid_at' => now(), 'paid_by_id' => $admin->id]);
        }

        $subscription = $charge->subscription;

        if ($subscription && in_array($subscription->status, [SubscriptionStatus::Teste, SubscriptionStatus::Inadimplente], true)) {
            $subscription->update(['status' => SubscriptionStatus::Ativa]);
        }

        return $charge->refresh();
    }

    public function markUnpaid(SubscriptionCharge $charge): SubscriptionCharge
    {
        $charge->update(['paid_at' => null, 'paid_by_id' => null]);

        return $charge->refresh();
    }

    public function markCharged(SubscriptionCharge $charge): void
    {
        $charge->update(['charged_at' => now()]);
    }

    public function label(SubscriptionCharge $charge): string
    {
        return $charge->cycle === BillingCycle::Anual
            ? 'Anuidade '.substr($charge->period, 0, 4).'/'.((int) substr($charge->period, 0, 4) + 1)
            : 'Mensalidade de '.PayoutService::periodLabel($charge->period);
    }

    public function stateFor(Subscription $subscription): array
    {
        $today = $this->today()->startOfDay();
        $open = $this->pendingFor($subscription);
        $last = $open ?? $subscription->charges()->whereNotNull('paid_at')->orderByDesc('period')->first();
        $free = $this->freeUntil($subscription);

        return [
            'auto_renew' => $subscription->auto_renew_status === 'authorized',
            'free_until' => $free && $free->greaterThan($today) ? BrazilianDate::date($free) : null,
            'charge' => $last ? $this->format($last, $today) : null,
        ];
    }

    public function format(SubscriptionCharge $charge, ?CarbonImmutable $today = null): array
    {
        $today ??= $this->today()->startOfDay();
        $due = CarbonImmutable::parse($charge->due_on->toDateString(), config('app.timezone'))->startOfDay();

        return [
            'id' => $charge->id,
            'label' => $this->label($charge),
            'amount' => (float) $charge->amount,
            'due_on' => BrazilianDate::date($due),
            'paid' => $charge->paid_at !== null,
            'paid_at' => BrazilianDate::dateTime($charge->paid_at),
            'charged_at' => BrazilianDate::dateTime($charge->charged_at),
            'due_today' => ! $charge->paid_at && $due->equalTo($today),
            'pay_url' => ! $charge->paid_at && app(PlatformPaymentService::class)->enabled() ? app(PlatformPaymentService::class)->linkFor($charge) : null,
            'paid_via' => $charge->paid_via,
            'free_by_referral' => $charge->referral_tenant_id !== null,
            'overdue' => ! $charge->paid_at && $due->lessThan($today),
        ];
    }

    public function overdue(?CarbonImmutable $now = null): Collection
    {
        $now ??= $this->today();
        $limit = $now->hour >= self::NOTICE_HOUR ? $now->toDateString() : $now->subDay()->toDateString();

        return SubscriptionCharge::query()
            ->with(['tenant', 'subscription'])
            ->unpaid()
            ->whereDate('due_on', '<=', $limit)
            ->whereHas('subscription', fn ($query) => $query->where('status', '!=', SubscriptionStatus::Cancelada->value))
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->orderBy('due_on')
            ->get();
    }

    public function monthOpening(?CarbonImmutable $now = null): ?array
    {
        $now ??= $this->today();

        if ($now->hour < self::NOTICE_HOUR || $now->day >= self::DUE_DAY) {
            return null;
        }

        $period = $now->format('Y-m');
        $charges = SubscriptionCharge::query()
            ->with('tenant')
            ->unpaid()
            ->where('period', $period)
            ->whereDate('due_on', $now->startOfMonth()->day(self::DUE_DAY)->toDateString())
            ->whereHas('subscription', fn ($query) => $query->where('status', '!=', SubscriptionStatus::Cancelada->value))
            ->get();

        if ($charges->isEmpty()) {
            return null;
        }

        $lines = $charges->map(fn (SubscriptionCharge $charge) => $charge->tenant?->name.' '.$this->money((float) $charge->amount))->implode('; ');

        return [
            'key' => 'charges-month:'.$period,
            'message' => 'Mensalidades de '.PayoutService::periodLabel($period).' (vencem dia '.self::DUE_DAY.'): '.$lines
                .'. Total '.$this->money((float) $charges->sum('amount')).'. Mande a cobrança em Financeiro → Assinaturas → Cobrar.',
        ];
    }

    public function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }

    public function forTenant(Tenant $tenant): ?SubscriptionCharge
    {
        return $tenant->subscription ? $this->pendingFor($tenant->subscription) : null;
    }
}
