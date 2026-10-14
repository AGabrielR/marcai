<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StorePanelOrderRequest;
use App\Models\Location;
use App\Models\Service;
use App\Services\LocationService;
use App\Services\OrderService;
use App\Services\ServiceService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected OrderService $orders,
        protected ServiceService $services,
        protected LocationService $locations,
    ) {}

    public function create(): Response
    {
        $tenant = $this->context->currentOrFail();

        abort_unless($tenant->sellsProducts(), 404);

        return Inertia::render('Panel/Orders/Create', [
            'products' => $this->services->getActive()->reject(fn (Service $product) => $product->requiresQuote())->map(fn (Service $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => $product->price === null ? null : (float) $product->price,
                'color' => $product->color,
                'image_url' => $product->image_url,
            ])->values(),
            'locations' => $tenant->usesLocations()
                ? $this->locations->getActive()->map(fn (Location $location) => [
                    'id' => $location->id,
                    'name' => $location->name,
                ])->values()
                : [],
            'delivery' => [
                'enabled' => $tenant->usesDelivery(),
                'fee' => (float) ($tenant->delivery_fee ?? 0),
            ],
            'today' => now($tenant->timezone)->toDateString(),
        ]);
    }

    public function store(StorePanelOrderRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        abort_unless($tenant->sellsProducts(), 404);

        $order = $this->orders->place($tenant, $request->validated(), fromPanel: true);

        return redirect()
            ->route('panel.appointments.index')
            ->with('success', "Pedido {$order->code} criado.");
    }
}
