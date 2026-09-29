<?php

namespace App\Http\Controllers\Panel;

use App\Enums\PromotionDiscountType;
use App\Enums\PromotionWindow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotion\StorePromotionRequest;
use App\Http\Requests\Promotion\UpdatePromotionRequest;
use App\Models\Promotion;
use App\Models\Service;
use App\Services\PromotionService;
use App\Services\ServiceService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PromotionController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected PromotionService $promotions,
        protected ServiceService $services,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Panel/Promotions/Index', [
            'promotions' => $this->promotions->getAll()->map(fn (Promotion $promotion) => $this->promotions->format($promotion))->values(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Panel/Promotions/Create', $this->formOptions());
    }

    public function store(StorePromotionRequest $request): RedirectResponse
    {
        $this->promotions->create($request->validated());

        return redirect()->route('panel.promotions.index')->with('success', 'Promoção criada.');
    }

    public function edit(Promotion $promotion): Response
    {
        return Inertia::render('Panel/Promotions/Edit', $this->formOptions() + [
            'promotion' => $this->promotions->format($promotion->load('services')),
        ]);
    }

    public function update(UpdatePromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $this->promotions->update($promotion, $request->validated());

        return redirect()->route('panel.promotions.index')->with('success', 'Promoção atualizada.');
    }

    public function toggle(Promotion $promotion): RedirectResponse
    {
        $promotion = $this->promotions->toggleActive($promotion);

        return back()->with('success', $promotion->active ? 'Promoção ativada.' : 'Promoção desativada.');
    }

    public function destroy(Promotion $promotion): RedirectResponse
    {
        $this->promotions->delete($promotion);

        return redirect()->route('panel.promotions.index')->with('success', 'Promoção removida. Quem já agendou com ela mantém o desconto.');
    }

    protected function formOptions(): array
    {
        $tenant = $this->context->currentOrFail();

        return [
            'services' => $this->services->getActive()
                ->map(fn (Service $service) => ['id' => $service->id, 'name' => $service->name, 'price' => $service->price === null ? null : (float) $service->price])
                ->values(),
            'windows' => PromotionWindow::options(),
            'discountTypes' => collect(PromotionDiscountType::cases())->map(fn ($case) => ['value' => $case->value, 'label' => $case->label()])->values(),
            'occasions' => $this->promotions->occasions(CarbonImmutable::now($tenant->timezone)->startOfDay()),
            'today' => now($tenant->timezone)->toDateString(),
        ];
    }
}
