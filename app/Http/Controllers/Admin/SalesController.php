<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Services\CommissionService;
use App\Services\ReferralService;
use App\Support\BrazilianDate;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class SalesController extends Controller
{
    public function __construct(
        protected CommissionService $commissions,
        protected ReferralService $referrals,
    ) {}

    public function index(): Response
    {
        $user = Auth::user();
        $partner = $user->partner;

        abort_unless($partner, 403);

        $subscriptions = Subscription::query()
            ->with(['tenant', 'plan'])
            ->where('partner_id', $partner->id)
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->get();

        $billable = $subscriptions->filter(fn (Subscription $item) => $item->status->billable());

        return Inertia::render('Admin/Sales', [
            'partner' => ['id' => $partner->id, 'name' => $partner->name, 'has_pix' => filled($partner->pix_key)],
            'payouts' => app(\App\Services\PayoutService::class)->forPartner($partner),
            'progress' => $this->commissions->progressFor($partner),
            'tiers' => $this->commissions->tiers()->map(fn ($tier) => [
                'name' => $tier->name,
                'min_clients' => $tier->min_clients,
                'percent' => (float) $tier->percent,
            ])->values(),
            'totals' => [
                'clients' => $billable->count(),
                'mrr' => round($billable->sum(fn (Subscription $item) => $this->referrals->priceAfterDiscount($item->tenant)), 2),
                'commission' => round($billable->sum(fn (Subscription $item) => $this->commissions->commissionFor($item)), 2),
            ],
            'clients' => $subscriptions
                ->sortByDesc(fn (Subscription $item) => $item->status->billable())
                ->map(fn (Subscription $item) => [
                    'id' => $item->tenant?->id,
                    'name' => $item->tenant?->name,
                    'plan' => $item->plan?->name,
                    'status' => [
                        'label' => $item->status->label(),
                        'color' => $item->status->billable() ? 'green' : 'zinc',
                    ],
                    'price' => $item->tenant ? $this->referrals->priceAfterDiscount($item->tenant) : 0,
                    'commission' => $this->commissions->commissionFor($item),
                    'started_on' => BrazilianDate::date($item->started_on),
                ])->values(),
        ]);
    }
}
