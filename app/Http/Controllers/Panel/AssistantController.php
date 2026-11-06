<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Assistant\ApplyAssistantActionRequest;
use App\Http\Requests\Assistant\SendAssistantMessageRequest;
use App\Models\AssistantMessage;
use App\Models\Service;
use App\Services\Assistant\AssistantService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AssistantController extends Controller
{
    public function __construct(
        protected AssistantService $assistant,
        protected TenantContext $context,
    ) {}

    public function show(): Response
    {
        $tenant = $this->context->currentOrFail();

        return Inertia::render('Panel/Assistant', [
            'enabled' => $this->assistant->enabled(),
            'messages' => $this->assistant->conversation(),
            'guide' => $this->assistant->guide($tenant),
            'remaining' => $this->assistant->remaining($tenant),
            'dailyLimit' => AssistantService::DAILY_LIMIT,
            'retentionDays' => AssistantService::RETENTION_DAYS,
            'interval' => (int) $tenant->slot_interval_minutes,
            'services' => Service::query()->active()->ordered()->get(['id', 'name']),
        ]);
    }

    public function send(SendAssistantMessageRequest $request): RedirectResponse
    {
        $this->assistant->send($this->context->currentOrFail(), $request->user(), $request->validated('text'), $request->file('file'));

        return redirect()->route('panel.assistant');
    }

    public function apply(ApplyAssistantActionRequest $request, AssistantMessage $message, int $index): RedirectResponse
    {
        $result = $this->assistant->apply($this->context->currentOrFail(), $message, $index, $request->validated('data', []));

        return back()->with('success', $result);
    }

    public function discard(AssistantMessage $message, int $index): RedirectResponse
    {
        $this->assistant->discard($message, $index);

        return back();
    }

    public function clear(Request $request): RedirectResponse
    {
        $this->assistant->clear();

        return redirect()->route('panel.assistant')->with('success', 'Conversa apagada.');
    }
}
