<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CostRecurrence;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StoreCostRequest;
use App\Http\Requests\Billing\StorePartnerRequest;
use App\Http\Requests\Billing\StorePlanRequest;
use App\Http\Requests\Billing\StoreSubscriptionRequest;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\SubscriptionChangeRequest;
use App\Models\PlatformCost;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\BillingService;
use App\Services\SubscriptionChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(protected BillingService $billing,
        protected SubscriptionChangeService $changes,
    ) {}

    public function index(): Response
    {
        app(\App\Services\SubscriptionChargeService::class)->generateCurrent();

        return Inertia::render('Admin/Billing', [
            'pendingChanges' => $this->changes->pending()
                ->map(fn ($item) => $this->changes->describe($item))
                ->values(),
            'summary' => $this->billing->summary(),
            'payouts' => app(\App\Services\PayoutService::class)->forAdmin(),
            'tenants' => $this->billing->byTenant(),
            'centralUrl' => rtrim(config('app.url'), '/'),
            'commissionRange' => $this->commissionRange(),
            'referralEach' => \App\Services\ReferralService::PERCENT_EACH,
            'partners' => $this->billing->byPartner(),
            'sellers' => \App\Models\Partner::with('seller')->get()->mapWithKeys(fn ($p) => [$p->id => $p->seller ? ['name' => $p->seller->name, 'email' => $p->seller->email, 'phone' => \App\Support\Phone::format($p->seller->phone), 'active' => $p->seller->active] : null]),
            'plans' => Plan::ordered()->get()->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'price' => (float) $plan->price,
                'referral_max_percent' => (int) $plan->referral_max_percent,
                'max_professionals' => $plan->max_professionals,
                'max_locations' => $plan->max_locations,
                'sort_order' => $plan->sort_order,
                'active' => $plan->active,
                'subscribers' => $plan->subscriptions()->count(),
                'annual_monthly' => \App\Enums\BillingCycle::Anual->monthlyFromPlan((float) $plan->price),
                'annual_total' => round((float) $plan->price * \App\Enums\BillingCycle::ANNUAL_MONTHS_PAID),
                'pix' => [
                    'monthly' => $plan->pixFor(\App\Enums\BillingCycle::Mensal),
                    'annual' => $plan->pixFor(\App\Enums\BillingCycle::Anual),
                ],
            ]),
            'costs' => PlatformCost::orderBy('name')->get()->map(fn (PlatformCost $cost) => [
                'id' => $cost->id,
                'name' => $cost->name,
                'category' => $cost->category,
                'amount' => (float) $cost->amount,
                'monthly' => $cost->monthlyAmount(),
                'notes' => $cost->notes,
                'recurrence' => ['value' => $cost->recurrence->value, 'label' => $cost->recurrence->label()],
                'active' => $cost->active,
                'notes' => $cost->notes,
            ]),
            'options' => [
                'tenants' => Tenant::orderBy('name')->get(['id', 'name'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name]),
                'plans' => Plan::active()->ordered()->get(['id', 'name', 'price', 'commission']),
                'partners' => Partner::active()->orderBy('name')->get(['id', 'name']),
                'statuses' => SubscriptionStatus::options(),
            'pendingChanges' => $this->changes->pending()
                ->map(fn ($item) => $this->changes->describe($item))
                ->values(),
                'recurrences' => CostRecurrence::options(),
            ],
        ]);
    }

    protected function commissionRange(): string
    {
        $percents = app(\App\Services\CommissionService::class)->tiers()->pluck('percent')->map(fn ($value) => (float) $value);

        if ($percents->isEmpty()) {
            return '—';
        }

        $label = fn (float $value) => rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',').'%';

        return $percents->min() === $percents->max() ? $label($percents->min()) : $label($percents->min()).' a '.$label($percents->max());
    }

    public function storePlan(StorePlanRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = Str::slug($data['name']).'-'.Str::lower(Str::random(4));

        Plan::create($data);

        return back()->with('success', 'Plano criado com sucesso.');
    }

    public function updatePlan(StorePlanRequest $request, Plan $plan): RedirectResponse
    {
        $plan->update($request->validated());

        return back()->with('success', 'Plano atualizado.');
    }

    public function updatePlanPix(\App\Http\Requests\Billing\UpdatePlanPixRequest $request, Plan $plan): RedirectResponse
    {
        $this->billing->updatePlanPix($plan, $request->validated(), $request->file('monthly_qr'), $request->file('annual_qr'));

        return back()->with('success', 'Pix de cobrança do plano salvo.');
    }

    public function sendCharge(Tenant $tenant): RedirectResponse
    {
        app(\App\Services\ChargeService::class)->send(\Illuminate\Support\Facades\Auth::user(), $tenant);

        return back()->with('success', 'Cobrança enviada para o painel de '.$tenant->name.'. Ela abre sozinha no próximo acesso e avisa no celular de quem ligou os avisos.');
    }

    public function markChargePaid(int $charge): RedirectResponse
    {
        $service = app(\App\Services\SubscriptionChargeService::class);
        $charge = $service->markPaid($service->findOrFail($charge), \Illuminate\Support\Facades\Auth::user());

        return back()->with('success', $service->label($charge).' de '.$charge->tenant?->name.' marcada como paga.');
    }

    public function markChargeUnpaid(int $charge): RedirectResponse
    {
        $service = app(\App\Services\SubscriptionChargeService::class);
        $charge = $service->markUnpaid($service->findOrFail($charge));

        return back()->with('success', $service->label($charge).' de '.$charge->tenant?->name.' voltou para em aberto.');
    }

    public function markPayoutPaid(int $payout): RedirectResponse
    {
        $service = app(\App\Services\PayoutService::class);
        $service->markPaid($service->findOrFail($payout), \Illuminate\Support\Facades\Auth::user());

        return back()->with('success', 'Repasse marcado como pago.');
    }

    public function destroyPlan(Plan $plan): RedirectResponse
    {
        $plan->delete();

        return back()->with('success', 'Plano removido.');
    }

    public function storePartner(StorePartnerRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $partner = Partner::create(collect($data)->except(['seller_name', 'seller_email', 'seller_phone', 'seller_password'])->all());
        $this->billing->syncSeller($partner, $data);

        return back()->with('success', 'Parceiro criado com sucesso.');
    }

    public function updatePartner(StorePartnerRequest $request, Partner $partner): RedirectResponse
    {
        $data = $request->validated();
        $partner->update(collect($data)->except(['seller_name', 'seller_email', 'seller_phone', 'seller_password'])->all());
        $this->billing->syncSeller($partner, $data);

        return back()->with('success', 'Parceiro atualizado.');
    }

    public function destroyPartner(Partner $partner): RedirectResponse
    {
        $partner->delete();

        return back()->with('success', 'Parceiro removido.');
    }

    public function storeCost(StoreCostRequest $request): RedirectResponse
    {
        PlatformCost::create($request->validated());

        return back()->with('success', 'Custo registrado.');
    }

    public function updateCost(StoreCostRequest $request, PlatformCost $cost): RedirectResponse
    {
        $cost->update($request->validated());

        return back()->with('success', 'Custo atualizado.');
    }

    public function destroyCost(PlatformCost $cost): RedirectResponse
    {
        $cost->delete();

        return back()->with('success', 'Custo removido.');
    }

    public function storeSubscription(StoreSubscriptionRequest $request): RedirectResponse
    {
        $this->billing->create($request->validated());

        return back()->with('success', 'Assinatura registrada.');
    }

    public function updateSubscription(StoreSubscriptionRequest $request, Subscription $subscription): RedirectResponse
    {
        $this->billing->update($subscription, $request->validated());

        return back()->with('success', 'Assinatura atualizada.');
    }

    public function destroySubscription(Subscription $subscription): RedirectResponse
    {
        $this->billing->delete($subscription);

        return back()->with('success', 'Assinatura removida.');
    }

    public function approveChange(SubscriptionChangeRequest $change): RedirectResponse
    {
        $this->changes->approve($change, \Illuminate\Support\Facades\Auth::user());

        return back()->with('success', 'Alteração aprovada.');
    }

    public function rejectChange(Request $request, SubscriptionChangeRequest $change): RedirectResponse
    {
        $this->changes->reject($change, \Illuminate\Support\Facades\Auth::user(), $request->string('note')->toString() ?: null);

        return back()->with('success', 'Alteração recusada.');
    }
}
