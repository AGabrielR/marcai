<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Professional\StoreProfessionalRequest;
use App\Http\Requests\Professional\UpdateProfessionalRequest;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Services\LocationService;
use App\Services\ProfessionalService;
use App\Services\ServiceService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ProfessionalController extends Controller
{
    public function __construct(
        protected ProfessionalService $professionals,
        protected LocationService $locations,
        protected ServiceService $services,
        protected TenantContext $context,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Panel/Professionals/Index', [
            'professionals' => $this->professionals->getAll()->map(fn (Professional $professional) => $this->format($professional)),
            'enabled' => $this->context->currentOrFail()->usesProfessionals(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Panel/Professionals/Create', [
            'locations' => $this->locationOptions(),
            'services' => $this->serviceOptions(),
        ]);
    }

    public function store(StoreProfessionalRequest $request): RedirectResponse
    {
        $this->professionals->create($request->validated());

        return redirect()
            ->route('panel.professionals.index')
            ->with('success', 'Profissional criado com sucesso.');
    }

    public function edit(Professional $professional): Response
    {
        return Inertia::render('Panel/Professionals/Edit', [
            'professional' => $this->format($professional),
            'locations' => $this->locationOptions(),
            'services' => $this->serviceOptions(),
        ]);
    }

    public function update(UpdateProfessionalRequest $request, Professional $professional): RedirectResponse
    {
        $this->professionals->update($professional, $request->validated());

        return redirect()
            ->route('panel.professionals.index')
            ->with('success', 'Profissional atualizado com sucesso.');
    }

    public function toggle(Professional $professional): RedirectResponse
    {
        $professional = $this->professionals->toggleActive($professional);

        return back()->with('success', $professional->active ? 'Profissional ativado.' : 'Profissional inativado.');
    }

    public function destroy(Professional $professional): RedirectResponse
    {
        $this->professionals->delete($professional);

        return redirect()
            ->route('panel.professionals.index')
            ->with('success', 'Profissional removido com sucesso.');
    }

    protected function locationOptions(): array
    {
        $tenant = $this->context->currentOrFail();

        if (! $tenant->usesLocations()) {
            return [];
        }

        return $this->locations->getActive()
            ->map(fn (Location $location) => ['id' => $location->id, 'name' => $location->name])
            ->values()
            ->all();
    }

    protected function serviceOptions(): array
    {
        return $this->services->getActive()
            ->map(fn (Service $service) => ['id' => $service->id, 'name' => $service->name])
            ->values()
            ->all();
    }

    protected function format(Professional $professional): array
    {
        return [
            'id' => $professional->id,
            'name' => $professional->name,
            'role' => $professional->role,
            'email' => $professional->email,
            'phone' => $professional->phone,
            'color' => $professional->color,
            'active' => $professional->active,
            'sort_order' => $professional->sort_order,
            'location_ids' => $professional->locations->pluck('id')->all(),
            'locations' => $professional->locations->pluck('name')->all(),
            'service_ids' => $professional->services->pluck('id')->all(),
            'services' => $professional->services->pluck('name')->all(),
            'appointments_count' => $professional->appointments_count ?? 0,
        ];
    }
}
