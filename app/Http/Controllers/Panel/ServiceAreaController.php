<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\ServiceArea\StoreServiceAreaRequest;
use App\Http\Requests\ServiceArea\UpdateServiceAreaRequest;
use App\Services\ServiceAreaService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServiceAreaController extends Controller
{
    public function __construct(
        protected ServiceAreaService $areas,
        protected TenantContext $context,
    ) {}

    public function toggle(Request $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        abort_if($tenant->sellsProducts(), 404);

        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $this->areas->setEnabled($tenant, (bool) $data['enabled']);

        return back()->with('success', $data['enabled'] ? 'Atendimento a domicílio ligado.' : 'Atendimento a domicílio desligado.');
    }

    public function store(StoreServiceAreaRequest $request): RedirectResponse
    {
        abort_if($this->context->currentOrFail()->sellsProducts(), 404);

        $this->areas->create($request->validated());

        return back()->with('success', 'Região adicionada.');
    }

    public function update(UpdateServiceAreaRequest $request, int $area): RedirectResponse
    {
        $this->areas->update($this->areas->findOrFail($area), $request->validated());

        return back()->with('success', 'Região atualizada.');
    }

    public function destroy(int $area): RedirectResponse
    {
        $this->areas->delete($this->areas->findOrFail($area));

        return back()->with('success', 'Região removida.');
    }
}
