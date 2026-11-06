<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\SetupAssistant\ApplySetupRequest;
use App\Http\Requests\SetupAssistant\ReadSetupRequest;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Services\SetupAssistantService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SetupAssistantController extends Controller
{
    public function __construct(protected SetupAssistantService $assistant) {}

    public function show(TenantContext $context): Response
    {
        return Inertia::render('Panel/SetupAssistant', [
            'enabled' => $this->assistant->enabled(),
            'draft' => session('setup_draft'),
            'existing' => [
                'services' => Service::query()->count(),
                'hours' => BusinessHour::query()->exists(),
            ],
            'interval' => (int) $context->currentOrFail()->slot_interval_minutes,
        ]);
    }

    public function read(ReadSetupRequest $request, TenantContext $context): RedirectResponse
    {
        $draft = $this->assistant->read($context->currentOrFail(), $request->validated('text'), $request->file('image'));

        session()->put('setup_draft', $draft);

        return redirect()->route('panel.setup-assistant');
    }

    public function discard(): RedirectResponse
    {
        session()->forget('setup_draft');

        return redirect()->route('panel.setup-assistant');
    }

    public function apply(ApplySetupRequest $request, TenantContext $context): RedirectResponse
    {
        $result = $this->assistant->apply(
            $context->currentOrFail(),
            $request->validated('services', []),
            $request->boolean('apply_hours') && $request->validated('days', []) !== [] ? $request->validated('days') : null,
        );

        session()->forget('setup_draft');

        $message = $result['services'] > 0
            ? ($result['services'] === 1 ? '1 item cadastrado.' : "{$result['services']} itens cadastrados.").($result['hours'] ? ' Horários atualizados.' : '')
            : 'Horários atualizados.';

        return redirect()->route($result['services'] > 0 ? 'panel.services.index' : 'panel.setup-assistant')->with('success', $message.' Confira e ajuste o que precisar.');
    }
}
