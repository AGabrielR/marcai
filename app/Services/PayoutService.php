<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Partner;
use App\Models\PartnerPayout;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\User;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class PayoutService
{
    public const DUE_DAY = 10;

    public const MONTHS = [
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril', 5 => 'maio', 6 => 'junho',
        7 => 'julho', 8 => 'agosto', 9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    ];

    public function __construct(
        protected CommissionService $commissions,
        protected ReferralService $referrals,
    ) {}

    public function getAll(): Collection
    {
        return PartnerPayout::query()->with('partner')->orderByDesc('period')->get();
    }

    public function findOrFail(int $id): PartnerPayout
    {
        return PartnerPayout::query()->with('partner')->findOrFail($id);
    }

    public function previousMonth(?CarbonImmutable $today = null): CarbonImmutable
    {
        $today ??= CarbonImmutable::now(config('app.timezone'));

        return $today->startOfMonth()->subMonthNoOverflow();
    }

    public static function periodLabel(string $period): string
    {
        [$year, $month] = array_map('intval', explode('-', $period));

        return self::MONTHS[$month].' de '.$year;
    }

    public function lines(Partner $partner, CarbonImmutable $month): array
    {
        if ($month->format('Y-m') >= SubscriptionChargeService::SINCE) {
            return $this->paidLines($partner, $month);
        }

        $start = $month->startOfMonth();
        $end = $month->endOfMonth();

        return Subscription::query()
            ->with(['tenant', 'plan', 'partner'])
            ->where('partner_id', $partner->id)
            ->where('status', SubscriptionStatus::Ativa->value)
            ->whereDate('started_on', '<=', $end->toDateString())
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->get()
            ->map(function (Subscription $subscription) use ($start) {
                $cycle = $subscription->cycle ?? BillingCycle::Mensal;
                $monthly = $this->commissions->commissionFor($subscription);

                if ($cycle === BillingCycle::Anual) {
                    if ((int) $subscription->started_on->month !== (int) $start->month) {
                        return null;
                    }

                    $paid = $subscription->tenant ? $this->referrals->priceAfterDiscount($subscription->tenant) : (float) $subscription->price;
                    $amount = round(BillingCycle::Anual->charge($paid) * $this->commissions->percentFor($subscription->partner) / 100, 2);
                } else {
                    $amount = $monthly;
                }

                if ($amount <= 0) {
                    return null;
                }

                return [
                    'tenant' => $subscription->tenant?->name,
                    'plan' => $subscription->plan?->name,
                    'cycle' => $cycle->label(),
                    'amount' => $amount,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    protected function paidLines(Partner $partner, CarbonImmutable $month): array
    {
        $percent = $this->commissions->percentFor($partner);

        return SubscriptionCharge::query()
            ->with(['tenant', 'subscription.plan'])
            ->where('period', $month->format('Y-m'))
            ->whereNotNull('paid_at')
            ->whereHas('subscription', fn ($query) => $query->where('partner_id', $partner->id))
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->get()
            ->map(function (SubscriptionCharge $charge) use ($percent) {
                $amount = round((float) $charge->amount * $percent / 100, 2);

                if ($amount <= 0) {
                    return null;
                }

                return [
                    'tenant' => $charge->tenant?->name,
                    'plan' => $charge->subscription?->plan?->name,
                    'cycle' => ($charge->cycle ?? BillingCycle::Mensal)->label(),
                    'amount' => $amount,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function generate(CarbonImmutable $month): Collection
    {
        $period = $month->format('Y-m');

        return Partner::query()->withTrashed()->get()->map(function (Partner $partner) use ($month, $period) {
            $payout = PartnerPayout::query()->where('partner_id', $partner->id)->where('period', $period)->first();

            if ($payout?->paid_at) {
                return $payout;
            }

            $lines = $this->lines($partner, $month);
            $amount = round(array_sum(array_column($lines, 'amount')), 2);

            if ($amount <= 0) {
                $payout?->forceDelete();

                return null;
            }

            return PartnerPayout::query()->updateOrCreate(
                ['partner_id' => $partner->id, 'period' => $period],
                ['amount' => $amount, 'details' => $lines],
            );
        })->filter()->values();
    }

    public function markPaid(PartnerPayout $payout, User $admin): PartnerPayout
    {
        if (! $payout->paid_at) {
            $payout->update(['paid_at' => now(), 'paid_by_id' => $admin->id]);
        }

        return $payout->refresh();
    }

    public function forAdmin(): array
    {
        $this->generate($this->previousMonth());

        return PartnerPayout::query()
            ->with('partner')
            ->where(fn ($query) => $query->whereNull('paid_at')->orWhere('paid_at', '>=', now()->subMonths(3)))
            ->orderByRaw('paid_at is not null')
            ->orderByDesc('period')
            ->get()
            ->map(fn (PartnerPayout $payout) => $this->format($payout, true))
            ->values()
            ->all();
    }

    public function forPartner(Partner $partner): array
    {
        return PartnerPayout::query()
            ->where('partner_id', $partner->id)
            ->orderByDesc('period')
            ->limit(12)
            ->get()
            ->map(fn (PartnerPayout $payout) => $this->format($payout, false))
            ->values()
            ->all();
    }

    public function format(PartnerPayout $payout, bool $withPix): array
    {
        return [
            'id' => $payout->id,
            'period' => $payout->period,
            'period_label' => self::periodLabel($payout->period),
            'amount' => (float) $payout->amount,
            'details' => $payout->details ?? [],
            'paid' => $payout->paid_at !== null,
            'paid_at' => BrazilianDate::dateTime($payout->paid_at),
            'due_on' => BrazilianDate::date(CarbonImmutable::createFromFormat('Y-m-d', $payout->period.'-01')->addMonthNoOverflow()->day(self::DUE_DAY)),
            'partner' => [
                'id' => $payout->partner?->id,
                'name' => $payout->partner?->name,
                'pix_key' => $withPix ? $payout->partner?->pix_key : null,
                'pix_name' => $withPix ? $payout->partner?->pix_name : null,
            ],
        ];
    }

    public function reminder(?CarbonImmutable $today = null): ?array
    {
        $today ??= CarbonImmutable::now(config('app.timezone'));

        if ($today->day < self::DUE_DAY) {
            return null;
        }

        $month = $this->previousMonth($today);
        $pending = $this->generate($month)->filter(fn (PartnerPayout $payout) => ! $payout->paid_at);

        if ($pending->isEmpty()) {
            return null;
        }

        $lines = $pending->map(fn (PartnerPayout $payout) => $payout->partner?->name.' R$ '.number_format((float) $payout->amount, 2, ',', '.')
            .($payout->partner?->pix_key ? '' : ' (sem chave Pix cadastrada)'))->implode('; ');
        $total = number_format((float) $pending->sum('amount'), 2, ',', '.');

        return [
            'key' => 'payout:'.$month->format('Y-m'),
            'message' => 'Dia de pagar os vendedores (comissões de '.self::periodLabel($month->format('Y-m')).'): '.$lines
                .'. Total R$ '.$total.'. As chaves Pix e o "Marcar como pago" estão em Financeiro → Repasses.',
        ];
    }
}
