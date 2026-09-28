<?php

namespace App\Services;

use App\Models\CommissionTier;
use App\Models\Partner;
use App\Models\Subscription;
use Illuminate\Support\Collection;

class CommissionService
{
    public function __construct(protected ReferralService $referrals) {}

    public function tiers(): Collection
    {
        return CommissionTier::query()->active()->ordered()->get();
    }

    public function activeClients(Partner $partner): int
    {
        return Subscription::query()
            ->where('partner_id', $partner->id)
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->get()
            ->filter(fn (Subscription $item) => $item->status->billable())
            ->count();
    }

    public function tierForClients(int $clients): ?CommissionTier
    {
        if ($clients < 1) {
            return null;
        }

        return $this->tiers()
            ->filter(fn (CommissionTier $tier) => $clients >= $tier->min_clients)
            ->last();
    }

    public function percentFor(Partner $partner): float
    {
        return (float) ($this->tierForClients($this->activeClients($partner))?->percent ?? 0);
    }

    public function commissionFor(Subscription $subscription): float
    {
        if (! $subscription->partner_id) {
            return 0.0;
        }

        $partner = $subscription->relationLoaded('partner')
            ? $subscription->partner
            : Partner::find($subscription->partner_id);

        if (! $partner) {
            return 0.0;
        }

        $tenant = $subscription->relationLoaded('tenant')
            ? $subscription->tenant
            : \App\Models\Tenant::find($subscription->tenant_id);

        $paid = $tenant
            ? $this->referrals->priceAfterDiscount($tenant)
            : (float) $subscription->price;

        return round($paid * $this->percentFor($partner) / 100, 2);
    }

    public function outlookFor(Partner $partner): array
    {
        $clients = $this->activeClients($partner);
        $current = $this->tierForClients($clients);
        $withOneMore = $this->tierForClients($clients + 1);

        return [
            'clients' => $clients,
            'percent' => (float) ($current?->percent ?? 0),
            'tier' => $current?->name,
            'next_percent' => (float) ($withOneMore?->percent ?? 0),
            'next_tier' => $withOneMore?->name,
        ];
    }

    public function progressFor(Partner $partner): array
    {
        $clients = $this->activeClients($partner);
        $current = $this->tierForClients($clients);
        $next = $this->tiers()->first(fn (CommissionTier $tier) => $tier->min_clients > $clients);

        return [
            'clients' => $clients,
            'tier' => $current ? [
                'name' => $current->name,
                'percent' => (float) $current->percent,
                'min_clients' => $current->min_clients,
            ] : null,
            'next_tier' => $next ? [
                'name' => $next->name,
                'percent' => (float) $next->percent,
                'min_clients' => $next->min_clients,
                'missing' => $next->min_clients - $clients,
            ] : null,
        ];
    }
}
