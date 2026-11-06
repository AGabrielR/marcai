<?php

namespace App\Http\Controllers\Panel;

use App\Enums\QuoteForm;
use App\Http\Controllers\Controller;
use App\Http\Requests\Service\StoreServiceRequest;
use App\Http\Requests\Service\UpdateServiceRequest;
use App\Models\Service;
use App\Services\ServiceService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    public function __construct(
        protected ServiceService $services,
        protected TenantContext $context,
    ) {}

    public function index(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Services/Index', [
            'services' => $this->services->getAll()->map(fn (Service $service) => $this->format($service)),
            'slotInterval' => $tenant->slot_interval_minutes,
            'assistant' => app(\App\Services\Assistant\AssistantService::class)->enabled() && $tenant->usesModule('assistant'),
        ]);
    }

    public function create(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Services/Create', [
            'slotInterval' => $tenant->slot_interval_minutes,
            'quoteForms' => QuoteForm::options($tenant->sellsProducts()),
            'places' => $tenant->usesHomeService() ? \App\Enums\ServicePlace::options() : [],
        ]);
    }

    public function store(StoreServiceRequest $request): RedirectResponse
    {
        $this->services->create($request->validated(), $request->file('image'));

        return redirect()
            ->route('panel.services.index')
            ->with('success', 'Serviço criado com sucesso.');
    }

    public function edit(Service $service): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Services/Edit', [
            'service' => $this->format($service),
            'slotInterval' => $tenant->slot_interval_minutes,
            'quoteForms' => QuoteForm::options($tenant->sellsProducts()),
            'places' => $tenant->usesHomeService() ? \App\Enums\ServicePlace::options() : [],
        ]);
    }

    public function update(UpdateServiceRequest $request, Service $service): RedirectResponse
    {
        $this->services->update(
            $service,
            $request->validated(),
            $request->file('image'),
            $request->boolean('remove_image')
        );

        return redirect()
            ->route('panel.services.index')
            ->with('success', 'Serviço atualizado com sucesso.');
    }

    public function toggle(Service $service): RedirectResponse
    {
        $service = $this->services->toggleActive($service);

        return back()->with('success', $service->active ? 'Serviço ativado.' : 'Serviço inativado.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        $this->services->delete($service);

        return redirect()
            ->route('panel.services.index')
            ->with('success', 'Serviço removido com sucesso.');
    }

    protected function format(Service $service): array
    {
        return [
            'id' => $service->id,
            'name' => $service->name,
            'slug' => $service->slug,
            'description' => $service->description,
            'price' => $service->price,
            'slots' => $service->slots,
            'capacity' => $service->isClass() ? $service->capacity : null,
            'quote_form' => $service->quote_form?->value,
            'place' => $service->placeOrDefault()->value,
            'color' => $service->color,
            'image_url' => $service->image_url,
            'active' => $service->active,
            'sort_order' => $service->sort_order,
            'appointments_count' => $service->appointments_count ?? 0,
        ];
    }
}
