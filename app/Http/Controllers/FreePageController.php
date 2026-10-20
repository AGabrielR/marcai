<?php

namespace App\Http\Controllers;

use App\Enums\FunnelEvent;
use App\Http\Requests\PublicSite\StoreFreePageRequest;
use App\Services\FunnelService;
use App\Services\ProspectService;
use App\Support\DemoTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FreePageController extends Controller
{
    public function __construct(
        protected ProspectService $prospects,
        protected FunnelService $funnel,
    ) {}

    public function show(Request $request): Response
    {
        return Inertia::render('Central/FreePage', [
            'niches' => collect(DemoTemplates::options())->map(fn (array $niche) => [
                'value' => $niche['value'],
                'label' => $niche['label'],
                'products' => $niche['products'],
            ])->values(),
            'result' => $request->session()->get('free_page'),
            'demoDays' => ProspectService::DEMO_DAYS,
            'seller' => $request->integer('vendedor') ?: null,
        ])->withViewData(app(\App\Services\SeoService::class)->central(
            'Página de agendamento grátis',
            'Monte grátis a página de agendamento ou de pedidos do seu negócio em poucos minutos e teste com seus clientes, sem cartão.',
            '/pagina-gratis',
        ));
    }

    public function store(StoreFreePageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $result = $this->prospects->requestFromSite($data, $data['seller'] ?? null);

        if ($result['prospect'] && ! $request->user()) {
            $this->funnel->record(FunnelEvent::PaginaPedida, $this->funnel->normalizeSource($data['origin'] ?? null));
        }

        return redirect()
            ->route('free-page', array_filter(['vendedor' => $data['seller'] ?? null]))
            ->with('free_page', [
                'status' => $result['status'],
                'url' => $result['url'],
                'name' => $data['name'],
                'products' => DemoTemplates::get($data['niche'])['mode'] === \App\Enums\TenantMode::Produtos,
            ]);
    }
}
