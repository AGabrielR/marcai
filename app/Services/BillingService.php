<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\Partner;
use App\Enums\UserRole;
use App\Models\User;
use App\Models\Plan;
use App\Models\PlatformCost;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Support\BrazilianDate;
use Illuminate\Support\Collection;

class BillingService
{
    public function __construct(
        protected CommissionService $commissions,
        protected ReferralService $referrals,
        protected SubscriptionChargeService $charges,
    ) {}

    public function getAll(): Collection
    {
        return Subscription::query()
            ->with(['tenant', 'plan', 'partner'])
            ->orderByDesc('started_on')
            ->get();
    }

    public function findOrFail(int $id): Subscription
    {
        return Subscription::with(['tenant', 'plan', 'partner'])->findOrFail($id);
    }

    public function create(array $data): Subscription
    {
        return Subscription::create($this->fill($data));
    }

    public function update(Subscription $subscription, array $data): Subscription
    {
        $subscription->update($this->fill($data, $subscription));

        if ($subscription->auto_renew_id && ($subscription->wasChanged('status') && $subscription->status === \App\Enums\SubscriptionStatus::Cancelada
            || $subscription->wasChanged('price') || $subscription->wasChanged('cycle'))) {
            app(PlatformPaymentService::class)->cancelAutoRenew($subscription);
        }

        return $subscription->refresh();
    }

    public function delete(Subscription $subscription): void
    {
        $subscription->delete();
    }

    protected function fill(array $data, ?Subscription $current = null): array
    {
        $plan = ! empty($data['plan_id']) ? Plan::find($data['plan_id']) : $current?->plan;
        $cycle = \App\Enums\BillingCycle::tryFrom((int) ($data['cycle'] ?? 0)) ?? $current?->cycle ?? \App\Enums\BillingCycle::Mensal;

        $data['cycle'] = $cycle->value;
        $data['price'] = $data['price'] ?? ($plan ? $cycle->monthlyFromPlan((float) $plan->price) : null) ?? $current?->price ?? 0;
        $data['commission'] = $data['commission'] ?? $plan?->commission ?? $current?->commission ?? 0;
        $data['started_on'] = $data['started_on'] ?? $current?->started_on?->toDateString() ?? now()->toDateString();

        if (array_key_exists('trial_ends_on', $data) && empty($data['trial_ends_on'])) {
            unset($data['trial_ends_on']);
        }

        $raw = $data['status'] ?? null;
        $status = ($raw instanceof SubscriptionStatus ? $raw : SubscriptionStatus::tryFrom((int) $raw)) ?? $current?->status ?? SubscriptionStatus::Teste;
        $trial = $data['trial_ends_on'] ?? $current?->trial_ends_on?->toDateString();

        if (! $trial && $status === SubscriptionStatus::Teste) {
            $trial = \Carbon\CarbonImmutable::parse($data['started_on'])->addMonthNoOverflow()->toDateString();
        }

        $data['trial_ends_on'] = $trial;

        return $data;
    }

    public function summary(): array
    {
        $subscriptions = Subscription::query()
            ->with(['tenant', 'plan', 'partner'])
            ->whereHas('tenant', fn ($query) => $query->counted())
            ->get();

        $billable = $subscriptions->filter(fn (Subscription $item) => $item->status->billable());
        $trial = $subscriptions->where('status', SubscriptionStatus::Teste);
        $cancelled = $subscriptions->where('status', SubscriptionStatus::Cancelada);

        $gross = round((float) $billable->sum('price'), 2);
        $referralDiscounts = $this->referrals->discountedMrr();
        $founderFree = $this->referrals->founderFree();
        $mrr = round($gross - $referralDiscounts - $founderFree['amount'], 2);
        $commissions = round($billable->sum(fn (Subscription $item) => $this->commissions->commissionFor($item)), 2);
        $costs = $this->monthlyCosts();

        $taxRate = 0.09;
        $gatewayRate = 0.035;

        $taxes = round($mrr * $taxRate, 2);
        $gateway = round($mrr * $gatewayRate, 2);
        $profit = round($mrr - $commissions - $costs - $taxes - $gateway, 2);

        return [
            'mrr' => $mrr,
            'mrr_gross' => $gross,
            'referral_discounts' => $referralDiscounts,
            'founder_free_count' => $founderFree['count'],
            'founder_free_amount' => $founderFree['amount'],
            'arr' => round(($mrr + $founderFree['amount']) * 12, 2),
            'active' => $billable->count(),
            'trial' => $trial->count(),
            'cancelled' => $cancelled->count(),
            'commissions' => $commissions,
            'costs' => $costs,
            'taxes' => $taxes,
            'gateway' => $gateway,
            'profit' => $profit,
            'margin' => $mrr > 0 ? (int) round(($profit / $mrr) * 100) : 0,
            'average_ticket' => $billable->count() > 0 ? round($mrr / $billable->count(), 2) : 0,
            'cost_per_tenant' => $billable->count() > 0 ? round($costs / $billable->count(), 2) : 0,
        ];
    }

    public function monthlyCosts(): float
    {
        return round(
            PlatformCost::active()->get()->sum(fn (PlatformCost $cost) => $cost->monthlyAmount()),
            2
        );
    }

    public function byTenant(): array
    {
        return Tenant::query()
            ->counted()
            ->with(['subscription.plan', 'subscription.partner'])
            ->orderBy('name')
            ->get()
            ->map(function (Tenant $tenant) {
                $subscription = $tenant->subscription;
                $commission = $subscription?->status->billable() ? $this->commissions->commissionFor($subscription) : 0.0;

                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'active' => $tenant->active,
                    'mode' => $tenant->mode->label(),
                    'primary_color' => $tenant->primary_color,
                    'logo_url' => $tenant->logo_url,
                    'url' => $tenant->url,
                    'owner' => $this->ownerContact($tenant),
                    'subscription' => $subscription ? [
                        'id' => $subscription->id,
                        'plan_id' => $subscription->plan_id,
                        'cycle_value' => ($subscription->cycle ?? \App\Enums\BillingCycle::Mensal)->value,
                        'plan' => $subscription->plan?->name,
                        'partner' => $subscription->partner?->name,
                        'price' => (float) $subscription->price,
                        'cycle' => ($subscription->cycle ?? \App\Enums\BillingCycle::Mensal)->label(),
                        'annual' => $subscription->cycle === \App\Enums\BillingCycle::Anual,
                        'charge' => $subscription->chargeAmount(),
                        'commission' => $commission,
                        'net' => round((float) $subscription->price - $commission, 2),
                        'status' => [
                            'value' => $subscription->status->value,
                            'label' => $subscription->status->label(),
                            'color' => $subscription->status->color(),
                        ],
                        'started_on' => BrazilianDate::date($subscription->started_on),
                        'billing' => $this->charges->stateFor($subscription),
                    ] : null,
                ];
            })
            ->all();
    }

    protected function ownerContact(Tenant $tenant): array
    {
        $owner = $tenant->users()->where('role', \App\Enums\UserRole::Cliente->value)->where('active', true)->orderBy('id')->first();

        return [
            'name' => $owner?->name,
            'whatsapp' => \App\Support\WhatsAppMessage::normalizePhone($owner?->phone ?: $tenant->phone),
        ];
    }

    public function updatePlanPix(Plan $plan, array $data, ?\Illuminate\Http\UploadedFile $monthlyQr, ?\Illuminate\Http\UploadedFile $annualQr): Plan
    {
        $payload = [
            'pix_monthly_code' => filled($data['pix_monthly_code'] ?? null) ? trim($data['pix_monthly_code']) : null,
            'pix_annual_code' => filled($data['pix_annual_code'] ?? null) ? trim($data['pix_annual_code']) : null,
        ];

        foreach (['monthly' => $monthlyQr, 'annual' => $annualQr] as $cycle => $file) {
            $column = "pix_{$cycle}_qr";
            $remove = (bool) ($data["remove_{$cycle}_qr"] ?? false);

            if (($file || $remove) && $plan->{$column}) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($plan->{$column});
                $payload[$column] = null;
            }

            if ($file) {
                $payload[$column] = $file->store('plans', 'public');
            }
        }

        $plan->update($payload);

        return $plan->refresh();
    }

    public function byPartner(): array
    {
        return Partner::query()
            ->with('subscriptions')
            ->orderBy('name')
            ->get()
            ->map(function (Partner $partner) {
                $billable = $partner->subscriptions->filter(fn (Subscription $item) => $item->status->billable());

                return [
                    'id' => $partner->id,
                    'name' => $partner->name,
                    'email' => $partner->email,
                    'phone' => $partner->phone,
                    'document' => $partner->document,
                    'pix_key' => $partner->pix_key,
                    'pix_name' => $partner->pix_name,
                    'active' => $partner->active,
                    'clients' => $billable->count(),
                    'mrr' => round((float) $billable->sum('price'), 2),
                    'commission' => round($billable->sum(fn (Subscription $item) => $this->commissions->commissionFor($item)), 2),
                    'progress' => $this->commissions->progressFor($partner),
                ];
            })
            ->all();
    }
    public function syncSeller(Partner $partner, array $data): void
    {
        $querAcesso = filled($data['seller_name'] ?? null)
            || filled($data['seller_email'] ?? null)
            || filled($data['seller_phone'] ?? null);

        if (! $querAcesso) {
            return;
        }

        $seller = $partner->seller;

        if (! $seller) {
            User::create([
                'tenant_id' => null,
                'partner_id' => $partner->id,
                'name' => $data['seller_name'] ?? $partner->name,
                'email' => $data['seller_email'] ?? null,
                'phone' => $data['seller_phone'] ?? null,
                'password' => $data['seller_password'],
                'role' => UserRole::Vendedor,
                'active' => true,
            ]);

            return;
        }

        $payload = array_filter([
            'name' => $data['seller_name'] ?? null,
            'email' => $data['seller_email'] ?? null,
            'phone' => $data['seller_phone'] ?? null,
            'password' => $data['seller_password'] ?? null,
        ], fn ($value) => filled($value));

        if ($payload !== []) {
            $seller->update($payload);
        }
    }
}
