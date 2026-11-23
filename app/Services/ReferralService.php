<?php

namespace App\Services;

use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\Tenant;

class ReferralService
{
    public const PERCENT_EACH = 10;

    public const MAX_PERCENT = 50;

    public function activeReferrals(Tenant $tenant): int
    {
        return Tenant::query()
            ->counted()
            ->where('referred_by_id', $tenant->id)
            ->with('subscription')
            ->get()
            ->filter(fn (Tenant $referred) => $referred->subscription?->status->billable())
            ->count();
    }

    public function maxPercentFor(Tenant $tenant): int
    {
        $cap = $tenant->subscription?->plan?->referral_max_percent;

        return (int) ($cap ?? self::MAX_PERCENT);
    }

    public function discountPercent(Tenant $tenant): int
    {
        return (int) min($this->maxPercentFor($tenant), $this->activeReferrals($tenant) * self::PERCENT_EACH);
    }

    public function discountFor(Tenant $tenant): float
    {
        $subscription = $tenant->subscription;

        if (! $subscription || ! $subscription->status->billable() || $subscription->founder) {
            return 0.0;
        }

        return round((float) $subscription->price * $this->discountPercent($tenant) / 100, 2);
    }

    public function priceAfterDiscount(Tenant $tenant): float
    {
        $subscription = $tenant->subscription;

        if (! $subscription) {
            return 0.0;
        }

        return round((float) $subscription->price - $this->discountFor($tenant), 2);
    }

    public function earnedFreeMonths(Tenant $tenant): array
    {
        return SubscriptionCharge::query()
            ->whereNotNull('paid_at')
            ->where('amount', '>', 0)
            ->whereHas('tenant', fn ($query) => $query->counted()->where('referred_by_id', $tenant->id))
            ->distinct()
            ->orderBy('tenant_id')
            ->pluck('tenant_id')
            ->all();
    }

    public function usedFreeMonths(Subscription $subscription): array
    {
        return SubscriptionCharge::query()
            ->where('subscription_id', $subscription->id)
            ->whereNotNull('referral_tenant_id')
            ->pluck('referral_tenant_id')
            ->all();
    }

    public function nextFreeMonth(Subscription $subscription): ?int
    {
        if (! $subscription->founder || ! $subscription->tenant) {
            return null;
        }

        $left = array_diff($this->earnedFreeMonths($subscription->tenant), $this->usedFreeMonths($subscription));

        return $left === [] ? null : (int) reset($left);
    }

    public function summaryFor(Tenant $tenant): array
    {
        $subscription = $tenant->subscription;

        if ($subscription?->founder) {
            $earned = count($this->earnedFreeMonths($tenant));
            $used = count($this->usedFreeMonths($subscription));

            return [
                'founder' => true,
                'referrals' => $this->activeReferrals($tenant),
                'free_earned' => $earned,
                'free_used' => $used,
                'free_left' => max(0, $earned - $used),
            ];
        }

        $referrals = $this->activeReferrals($tenant);
        $percent = $this->discountPercent($tenant);
        $max = $this->maxPercentFor($tenant);
        $missing = $percent >= $max
            ? 0
            : (int) ceil(($max - $percent) / self::PERCENT_EACH);

        return [
            'founder' => false,
            'referrals' => $referrals,
            'percent' => $percent,
            'discount' => $this->discountFor($tenant),
            'price_after' => $this->priceAfterDiscount($tenant),
            'missing_to_max' => $missing,
            'percent_each' => self::PERCENT_EACH,
            'max_percent' => $max,
        ];
    }

    public function founderFree(): array
    {
        $period = now(config('app.timezone'))->format('Y-m');

        $subscriptions = Subscription::query()
            ->with('tenant')
            ->where('founder', true)
            ->billable()
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->get()
            ->filter(fn (Subscription $subscription) => $this->nextFreeMonth($subscription) !== null
                || SubscriptionCharge::query()->where('subscription_id', $subscription->id)->where('period', $period)->whereNotNull('referral_tenant_id')->exists());

        return [
            'count' => $subscriptions->count(),
            'amount' => round((float) $subscriptions->sum('price'), 2),
        ];
    }

    public function discountedMrr(): float
    {
        return round(
            Tenant::query()
                ->counted()
                ->with('subscription')
                ->get()
                ->sum(fn (Tenant $tenant) => $tenant->subscription && $tenant->subscription->status->billable()
                    ? $this->discountFor($tenant)
                    : 0),
            2
        );
    }
}
