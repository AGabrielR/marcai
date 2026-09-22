<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Location\StoreLocationRequest;
use App\Http\Requests\Location\UpdateLocationRequest;
use App\Models\Location;
use App\Services\LocationService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class LocationController extends Controller
{
    public function __construct(protected LocationService $locations) {}

    public function index(): Response
    {
        return Inertia::render('Panel/Locations/Index', [
            'locations' => $this->locations->getAll()->map(fn (Location $location) => $this->format($location)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Panel/Locations/Create');
    }

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        $this->locations->create($request->validated());

        return redirect()
            ->route('panel.locations.index')
            ->with('success', 'Local criado com sucesso.');
    }

    public function edit(Location $location): Response
    {
        return Inertia::render('Panel/Locations/Edit', [
            'location' => $this->format($location),
        ]);
    }

    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse
    {
        $this->locations->update($location, $request->validated());

        return redirect()
            ->route('panel.locations.index')
            ->with('success', 'Local atualizado com sucesso.');
    }

    public function toggle(Location $location): RedirectResponse
    {
        $location = $this->locations->toggleActive($location);

        return back()->with('success', $location->active ? 'Local ativado.' : 'Local inativado.');
    }

    public function destroy(Location $location): RedirectResponse
    {
        $this->locations->delete($location);

        return redirect()
            ->route('panel.locations.index')
            ->with('success', 'Local removido com sucesso.');
    }

    protected function format(Location $location): array
    {
        return [
            'id' => $location->id,
            'name' => $location->name,
            'slug' => $location->slug,
            'address' => $location->address,
            'reference' => $location->reference,
            'active' => $location->active,
            'sort_order' => $location->sort_order,
            'appointments_count' => $location->appointments_count ?? 0,
        ];
    }
}
