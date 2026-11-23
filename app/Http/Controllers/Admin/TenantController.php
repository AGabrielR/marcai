<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantMode;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreTenantRequest;
use App\Http\Requests\Tenant\UpdateTenantRequest;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use App\Services\SubscriptionChangeService;
use App\Services\TenantService;
use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function __construct(
        protected TenantService $tenants,
        protected BillingService $billing,
        protected SubscriptionChangeService $changes,
    ) {}

    protected function sellerPartnerId(): ?int
    {
        $user = \Illuminate\Support\Facades\Auth::user();

        return $user && $user->isSeller() ? $user->partner_id : null;
    }

    protected function guardSellerAccess(Tenant $tenant): void
    {
        $partnerId = $this->sellerPartnerId();

        if ($partnerId === null) {
            return;
        }

        abort_unless($tenant->subscription?->partner_id === $partnerId, 403);
    }

    protected function planOptions(): array
    {
        $sellerPartnerId = $this->sellerPartnerId();
        $commissions = app(\App\Services\CommissionService::class);

        return [
            'plans' => Plan::active()->ordered()->get()->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => (float) $plan->price,
                'annual_monthly' => \App\Enums\BillingCycle::Anual->monthlyFromPlan((float) $plan->price),
                'commission' => (float) $plan->commission,
                'max_professionals' => $plan->max_professionals,
                'max_locations' => $plan->max_locations,
                'description' => $plan->description,
            ])->values(),
            'partners' => Partner::active()
                ->when($sellerPartnerId !== null, fn ($query) => $query->whereKey($sellerPartnerId))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Partner $partner) => [
                    'id' => $partner->id,
                    'name' => $partner->name,
                    'commission' => $commissions->outlookFor($partner),
                ])
                ->values(),
            'seller_partner_id' => $sellerPartnerId,
            'statuses' => SubscriptionStatus::options(),
            'cycles' => \App\Enums\BillingCycle::options(),
            'referrers' => Tenant::query()
                ->counted()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Tenant $item) => ['id' => $item->id, 'name' => $item->name])
                ->values(),
            'referral_rules' => [
                'percent_each' => \App\Services\ReferralService::PERCENT_EACH,
                'max_percent' => \App\Services\ReferralService::MAX_PERCENT,
                'caps' => Plan::active()->ordered()->get()->map(fn (Plan $plan) => ['name' => $plan->name, 'max' => (int) $plan->referral_max_percent])->values(),
            ],
        ];
    }

    public function index(Request $request): Response
    {
        $search = $request->string('search')->toString() ?: null;
        $status = $request->string('status')->toString() ?: null;

        $partnerId = $this->sellerPartnerId();

        $tenants = $this->tenants->getAll($search, $status)
            ->when($partnerId !== null, fn ($items) => $items->filter(
                fn (Tenant $tenant) => $tenant->subscription?->partner_id === $partnerId
            ))
            ->values();

        $lastSeen = $partnerId === null
            ? User::query()
                ->whereIn('tenant_id', $tenants->pluck('id'))
                ->whereNotNull('last_seen_at')
                ->groupBy('tenant_id')
                ->selectRaw('tenant_id, max(last_seen_at) as seen')
                ->pluck('seen', 'tenant_id')
            : collect();

        return Inertia::render('Admin/Tenants/Index', [
            'tenants' => $tenants->map(fn (Tenant $tenant) => $this->format($tenant) + [
                'last_seen' => $lastSeen->has($tenant->id) ? BrazilianDate::dateTime(CarbonImmutable::parse($lastSeen[$tenant->id])) : null,
            ]),
            'filters' => ['search' => $search, 'status' => $status],
            'metrics' => $partnerId === null ? $this->tenants->metrics() : null,
            'isSeller' => $partnerId !== null,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Tenants/Create', [
            'centralDomain' => config('app.central_domain'),
            'tenantPort' => config('app.tenant_port'),
            'modes' => TenantMode::options(),
            'billing' => $this->planOptions(),
        ]);
    }

    public function store(StoreTenantRequest $request): RedirectResponse
    {
        $data = $request->validated();

        if ($this->sellerPartnerId() !== null) {
            $data['is_demo'] = false;
        }

        $tenant = $this->tenants->create($data);
        $this->syncSubscription($tenant, $data);

        return redirect()
            ->route('admin.tenants.edit', $tenant)
            ->with('success', 'Cliente criado com sucesso.');
    }

    public function edit(Tenant $tenant): Response
    {
        $this->guardSellerAccess($tenant);

        $owner = $tenant->users()->where('role', UserRole::Cliente->value)->orderBy('id')->first();

        return Inertia::render('Admin/Tenants/Edit', [
            'tenant' => $this->format($tenant),
            'owner' => $owner ? ['name' => $owner->name, 'email' => $owner->email, 'phone' => \App\Support\Phone::format($owner->phone)] : null,
            'centralDomain' => config('app.central_domain'),
            'tenantPort' => config('app.tenant_port'),
            'modes' => TenantMode::options(),
            'billing' => $this->planOptions(),
            'subscription' => $this->subscriptionPayload($tenant),
            'quota' => app(\App\Services\PlanLimitService::class)->quota($tenant),
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $this->guardSellerAccess($tenant);

        $data = $request->validated();

        $this->tenants->update($tenant, collect($data)->except([
            'owner_name', 'owner_email', 'owner_phone', 'owner_password',
            'plan_id', 'partner_id', 'subscription_status', 'subscription_price', 'subscription_cycle', 'subscription_trial_ends_on',
            'subscription_founder', 'subscription_commission', 'started_on',
            ...($this->sellerPartnerId() !== null ? ['active', 'is_demo', 'referred_by_id'] : []),
        ])->all());
        $this->tenants->syncOwner($tenant, $data);
        $this->syncSubscription($tenant, $data);

        return redirect()
            ->route('admin.tenants.index')
            ->with('success', 'Cliente atualizado com sucesso.');
    }

    public function toggle(Tenant $tenant): RedirectResponse
    {
        $this->guardSellerAccess($tenant);

        if ($this->sellerPartnerId() !== null) {
            $this->changes->requestDeactivation($tenant, \Illuminate\Support\Facades\Auth::user());

            return back()->with('success', $tenant->active
                ? 'Pedido de inativação enviado para aprovação.'
                : 'Pedido de ativação enviado para aprovação.');
        }

        $tenant = $this->tenants->toggleActive($tenant);

        return back()->with('success', $tenant->active ? 'Cliente ativado.' : 'Cliente inativado.');
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        $this->guardSellerAccess($tenant);

        if ($this->sellerPartnerId() !== null) {
            $this->changes->requestRemoval($tenant, \Illuminate\Support\Facades\Auth::user());

            return redirect()
                ->route('admin.tenants.index')
                ->with('success', 'Pedido de exclusão enviado para aprovação.');
        }

        $this->tenants->delete($tenant);

        return redirect()
            ->route('admin.tenants.index')
            ->with('success', 'Cliente removido com sucesso.');
    }

    protected function subscriptionPayload(Tenant $tenant): ?array
    {
        $subscription = $tenant->subscription;

        if (! $subscription) {
            return null;
        }

        return [
            'id' => $subscription->id,
            'plan_id' => $subscription->plan_id,
            'partner_id' => $subscription->partner_id,
            'status' => $subscription->status->value,
            'price' => (float) $subscription->price,
            'cycle' => ($subscription->cycle ?? \App\Enums\BillingCycle::Mensal)->value,
            'commission' => (float) $subscription->commission,
            'started_on' => $subscription->started_on?->toDateString(),
            'trial_ends_on' => $subscription->trial_ends_on?->toDateString(),
            'founder' => $subscription->founder,
            'counted_partner_id' => ! $tenant->is_demo && $subscription->status->billable() ? $subscription->partner_id : null,
        ];
    }

    protected function syncSubscription(Tenant $tenant, array $data): void
    {
        if (empty($data['plan_id'])) {
            return;
        }

        $sellerPartnerId = $this->sellerPartnerId();
        $existingBefore = $tenant->subscription;

        if ($sellerPartnerId !== null && $existingBefore) {
            $changes = $this->changes->diff($tenant, $data);

            if ($changes !== []) {
                $this->changes->request($tenant, \Illuminate\Support\Facades\Auth::user(), $changes);
            }

            return;
        }

        $payload = [
            'tenant_id' => $tenant->id,
            'plan_id' => $data['plan_id'],
            'partner_id' => $sellerPartnerId ?? ($data['partner_id'] ?? null),
            'status' => $data['subscription_status'] ?? SubscriptionStatus::Teste->value,
            'price' => $data['subscription_price'] ?? null,
            'cycle' => $data['subscription_cycle'] ?? null,
            'trial_ends_on' => $data['subscription_trial_ends_on'] ?? null,
            'founder' => $sellerPartnerId === null ? (bool) ($data['subscription_founder'] ?? false) : (bool) $existingBefore?->founder,
            'commission' => $data['subscription_commission'] ?? null,
            'started_on' => $data['started_on'] ?? now()->toDateString(),
        ];

        $existing = $tenant->subscription;

        if ($existing) {
            $this->billing->update($existing, $payload);

            return;
        }

        $this->billing->create($payload);
    }

    protected function format(Tenant $tenant): array
    {
        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'segment' => $tenant->segment,
            'mode' => $tenant->mode->value,
            'delivery_enabled' => $tenant->delivery_enabled,
            'delivery_fee' => $tenant->delivery_fee,
            'email' => $tenant->email,
            'phone' => $tenant->phone,
            'address' => $tenant->address,
            'active' => $tenant->active,
            'is_demo' => $tenant->is_demo,
            'referred_by_id' => $tenant->referred_by_id,
            'referral' => app(\App\Services\ReferralService::class)->summaryFor($tenant),
            'primary_color' => $tenant->primary_color,
            'secondary_color' => $tenant->secondary_color,
            'logo_url' => $tenant->logo_url,
            'timezone' => $tenant->timezone,
            'slot_interval_minutes' => $tenant->slot_interval_minutes,
            'min_notice_minutes' => $tenant->min_notice_minutes,
            'max_advance_days' => $tenant->max_advance_days,
            'reminder_minutes_before' => $tenant->reminder_minutes_before,
            'url' => $tenant->url,
            'appointments_count' => $tenant->appointments_count ?? 0,
            'services_count' => $tenant->services_count ?? 0,
            'created_at' => BrazilianDate::date($tenant->created_at),
        ];
    }
}
