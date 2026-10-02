<?php

namespace App\Services;

use App\Models\Subscription;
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

        if (! $subscription || ! $subscription->status->billable()) {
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

    public function summaryFor(Tenant $tenant): array
    {
        $referrals = $this->activeReferrals($tenant);
        $percent = $this->discountPercent($tenant);
        $max = $this->maxPercentFor($tenant);
        $missing = $percent >= $max
            ? 0
            : (int) ceil(($max - $percent) / self::PERCENT_EACH);

        return [
            'referrals' => $referrals,
            'percent' => $percent,
            'discount' => $this->discountFor($tenant),
            'price_after' => $this->priceAfterDiscount($tenant),
            'missing_to_max' => $missing,
            'percent_each' => self::PERCENT_EACH,
            'max_percent' => $max,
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
