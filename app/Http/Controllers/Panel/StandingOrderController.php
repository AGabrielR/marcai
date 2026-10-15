<?php

namespace App\Http\Controllers\Panel;

use App\Enums\FulfillmentType;
use App\Enums\Weekday;
use App\Http\Controllers\Controller;
use App\Http\Requests\Club\StoreStandingOrderRequest;
use App\Http\Requests\Club\UpdateStandingOrderRequest;
use App\Models\BusinessHour;
use App\Models\ClubMembership;
use App\Models\ClubStandingOrder;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\StandingOrderService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class StandingOrderController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected StandingOrderService $standing,
    ) {}

    protected function products(): bool
    {
        return $this->context->currentOrFail()->sellsProducts();
    }

    public function create(ClubMembership $membership): Response
    {
        return $this->form($membership, null);
    }

    public function store(StoreStandingOrderRequest $request, ClubMembership $membership): RedirectResponse
    {
        $this->standing->create($membership, $request->validated());

        return redirect('/painel/clube?aba=membros')->with('success', $this->products()
            ? 'Pedido fixo criado. Os pedidos dos próximos 7 dias já estão na agenda.'
            : 'Horário fixo criado. As próximas semanas já estão reservadas na agenda.');
    }

    public function edit(int $standing): Response
    {
        $order = $this->standing->findOrFail($standing);

        return $this->form($order->membership, $order);
    }

    public function update(UpdateStandingOrderRequest $request, int $standing): RedirectResponse
    {
        $this->standing->update($this->standing->findOrFail($standing), $request->validated());

        return redirect('/painel/clube?aba=membros')->with('success', $this->products()
            ? 'Pedido fixo atualizado. Os pedidos já criados continuam como estavam.'
            : 'Horário fixo atualizado. Os horários já marcados continuam como estavam; ajuste na agenda se precisar.');
    }

    public function toggle(int $standing): RedirectResponse
    {
        $order = $this->standing->toggleActive($this->standing->findOrFail($standing));
        $name = $this->products() ? 'Pedido fixo' : 'Horário fixo';

        return back()->with('success', $order->active ? "{$name} retomado." : "{$name} pausado.");
    }

    public function destroy(int $standing): RedirectResponse
    {
        $this->standing->delete($this->standing->findOrFail($standing));

        return back()->with('success', $this->products()
            ? 'Pedido fixo removido. Os pedidos já criados continuam na agenda.'
            : 'Horário fixo removido. Os horários já marcados continuam na agenda.');
    }

    protected function form(ClubMembership $membership, ?ClubStandingOrder $order): Response
    {
        $tenant = $this->context->currentOrFail();
        $membership->loadMissing(['customer', 'plan']);

        if (! $tenant->sellsProducts()) {
            return $this->slotForm($tenant, $membership, $order);
        }

        return Inertia::render('Panel/Club/StandingOrder', [
            'membership' => [
                'id' => $membership->id,
                'customer' => $membership->customer?->name ?? 'Cliente removido',
                'plan' => $membership->plan?->name,
            ],
            'standing' => $order ? $this->standing->format($order->load('items.product')) : null,
            'products' => Service::query()->active()->orderBy('name')->get(['id', 'name', 'price'])
                ->map(fn (Service $product) => ['id' => $product->id, 'name' => $product->name, 'price' => (float) $product->price])
                ->values(),
            'weekdays' => collect(Weekday::cases())->map(fn (Weekday $day) => ['value' => $day->value, 'label' => $day->label()])->values(),
            'windows' => $this->standing->windowsFor($tenant),
            'fulfillments' => collect(FulfillmentType::options())
                ->reject(fn (array $option) => $option['value'] === FulfillmentType::Entrega->value && ! $tenant->usesDelivery())
                ->values(),
            'locations' => $tenant->usesLocations()
                ? Location::query()->active()->orderBy('name')->get(['id', 'name'])->values()
                : [],
        ]);
    }

    protected function slotForm(Tenant $tenant, ClubMembership $membership, ?ClubStandingOrder $order): Response
    {
        $covered = $membership->plan
            ? $membership->plan->services()->withoutGlobalScope('tenant')->pluck('services.id')->all()
            : [];

        return Inertia::render('Panel/Club/FixedSlot', [
            'membership' => [
                'id' => $membership->id,
                'customer' => $membership->customer?->name ?? 'Cliente removido',
                'plan' => $membership->plan?->name,
                'uses_per_cycle' => $membership->plan?->uses_per_cycle,
                'per_week' => (bool) $membership->plan?->countsWeekly(),
                'per_package' => (bool) $membership->plan?->isPackage(),
                'schedule' => $membership->plan?->scheduleLabel(),
            ],
            'standing' => $order ? $this->standing->format($order) : null,
            'services' => Service::query()->active()->whereIn('id', $covered)->orderBy('name')->get()
                ->map(fn (Service $service) => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'duration' => $service->slots * max(5, (int) $tenant->slot_interval_minutes),
                ])
                ->values(),
            'weekdays' => collect(Weekday::cases())->map(fn (Weekday $day) => ['value' => $day->value, 'label' => $day->label()])->values(),
            'windows' => $this->standing->windowsFor($tenant),
            'periods' => BusinessHour::query()->orderBy('opens_at')->get()
                ->groupBy(fn (BusinessHour $hour) => $hour->weekday instanceof Weekday ? $hour->weekday->value : (int) $hour->weekday)
                ->map(fn ($hours) => $hours->map(fn (BusinessHour $hour) => [substr($hour->opens_at, 0, 5), substr($hour->closes_at, 0, 5)])->values())
                ->all(),
            'professionals' => $tenant->usesProfessionals()
                ? Professional::query()->active()->orderBy('name')->get(['id', 'name'])->values()
                : [],
            'locations' => $tenant->usesLocations()
                ? Location::query()->active()->orderBy('name')->get(['id', 'name'])->values()
                : [],
        ]);
    }
}
