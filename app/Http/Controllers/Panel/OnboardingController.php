<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Services\OnboardingService;
use App\Support\QrCode;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected OnboardingService $onboarding,
    ) {}

    public function promote(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Promote', [
            'url' => $tenant->url,
            'displayUrl' => preg_replace('#^https?://#', '', $tenant->url),
            'qr' => QrCode::svg($tenant->url),
            'shared' => $tenant->link_shared_at !== null,
        ]);
    }

    public function shared(): RedirectResponse
    {
        $this->onboarding->markShared($this->context->currentOrFail());

        return back();
    }

    public function dismiss(): RedirectResponse
    {
        $this->onboarding->dismiss($this->context->currentOrFail());

        return back()->with('success', 'Primeiros passos escondidos. Eles continuam valendo em Divulgar e Configurações.');
    }
}
