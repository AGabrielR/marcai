<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateDepositPixRequest;
use App\Models\Service;
use App\Services\ProfessionalService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(
        protected ProfessionalService $professionals,
        protected TenantContext $context,
    ) {}

    public function edit(Request $request): Response
    {
        $professional = $this->professionals->ownProfessional($request->user());
        $takesQuotes = $professional && Service::query()->whereNotNull('quote_form')->exists();

        return Inertia::render('Panel/Account', [
            'depositPix' => $takesQuotes ? [
                'pix_key' => $professional->pix_key,
                'pix_name' => $professional->pix_name,
                'to_self' => (bool) $professional->deposit_to_self,
                'studio' => $this->context->currentOrFail()->name,
            ] : null,
        ]);
    }

    public function updateDepositPix(UpdateDepositPixRequest $request): RedirectResponse
    {
        $this->professionals->updateDepositPix($this->professionals->ownProfessional($request->user()), $request->validated());

        return back()->with('success', 'Chave Pix salva.');
    }
}
