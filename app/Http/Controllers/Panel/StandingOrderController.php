<?php

namespace App\Http\Controllers\Panel;

use App\Enums\FulfillmentType;
use App\Enums\Weekday;
use App\Http\Controllers\Controller;
use App\Http\Requests\Club\StoreStandingOrderRequest;
use App\Http\Requests\Club\UpdateStandingOrderRequest;
use App\Models\ClubMembership;
use App\Models\ClubStandingOrder;
use App\Models\Location;
use App\Models\Service;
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

    protected function guard(): void
    {
        abort_unless($this->context->currentOrFail()->sellsProducts(), 404);
    }

    public function create(ClubMembership $membership): Response
    {
        $this->guard();

        return $this->form($membership, null);
    }

    public function store(StoreStandingOrderRequest $request, ClubMembership $membership): RedirectResponse
    {
        $this->standing->create($membership, $request->validated());

        return redirect('/painel/clube?aba=membros')->with('success', 'Pedido fixo criado. Os pedidos dos próximos 7 dias já estão na agenda.');
    }

    public function edit(int $standing): Response
    {
        $this->guard();
        $order = $this->standing->findOrFail($standing);

        return $this->form($order->membership, $order);
    }

    public function update(UpdateStandingOrderRequest $request, int $standing): RedirectResponse
    {
        $this->standing->update($this->standing->findOrFail($standing), $request->validated());

        return redirect('/painel/clube?aba=membros')->with('success', 'Pedido fixo atualizado. Os pedidos já criados continuam como estavam.');
    }

    public function toggle(int $standing): RedirectResponse
    {
        $this->guard();
        $order = $this->standing->toggleActive($this->standing->findOrFail($standing));

        return back()->with('success', $order->active ? 'Pedido fixo retomado.' : 'Pedido fixo pausado.');
    }

    public function destroy(int $standing): RedirectResponse
    {
        $this->guard();
        $this->standing->delete($this->standing->findOrFail($standing));

        return back()->with('success', 'Pedido fixo removido. Os pedidos já criados continuam na agenda.');
    }

    protected function form(ClubMembership $membership, ?ClubStandingOrder $order): Response
    {
        $tenant = $this->context->currentOrFail();
        $membership->loadMissing(['customer', 'plan']);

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
}
