<?php

namespace App\Http\Controllers\Panel;

use App\Enums\QuoteAttachmentKind;
use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quote\RespondQuoteRequest;
use App\Http\Requests\Quote\StoreDraftRequest;
use App\Http\Requests\Quote\UpdateQuoteSettingsRequest;
use App\Models\Professional;
use App\Models\QuoteRequest;
use App\Services\QuoteService;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteController extends Controller
{
    public function __construct(
        protected QuoteService $quotes,
        protected TenantContext $context,
    ) {}

    public function index(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();
        $chosen = $request->integer('pedido') ? QuoteRequest::query()->with(['service', 'professional', 'attachments'])->find($request->integer('pedido')) : null;
        $status = $chosen?->status ?? QuoteStatus::tryFrom($request->integer('etapa')) ?? QuoteStatus::Novo;
        $quotes = $this->quotes->getAll($status);
        $selected = $chosen ?? $quotes->first();

        return Inertia::render('Panel/Quotes/Index', [
            'status' => $status->value,
            'quotes' => $quotes->map(fn (QuoteRequest $quote) => [
                'id' => $quote->id,
                'customer_name' => $quote->customer_name,
                'excerpt' => Str::limit($quote->description, 90),
                'summary' => collect($this->quotes->detailLines($quote))->pluck('value')->push(($photos = $quote->attachments->where('kind', QuoteAttachmentKind::Referencia)->count()) ? $photos.' foto(s)' : null)->filter()->implode(' · '),
                'created_at' => BrazilianDate::dateTime($quote->created_at),
                'session' => ($next = $quote->appointments->first())
                    ? ($tenant->sellsProducts() ? 'Encomenda em ' : 'Sessão em ').$next->scheduled_date->format('d/m').' às '.substr((string) $next->start_time, 0, 5)
                    : null,
            ])->values(),
            'counts' => $this->quotes->counts(),
            'statuses' => collect(QuoteStatus::ordered())->map(fn (QuoteStatus $item) => ['value' => $item->value, 'label' => $item->labelFor($tenant->sellsProducts())])->values(),
            'selected' => $selected ? $this->quotes->formatForPanel($selected) : null,
            'durations' => $this->quotes->durationOptions(),
            'professionals' => $tenant->usesProfessionals()
                ? Professional::query()->active()->orderBy('name')->get(['id', 'name'])->values()
                : [],
            'hasQuoteServices' => $this->quotes->quoteServices($tenant)->isNotEmpty(),
            'settings' => $this->quotes->settings($tenant),
        ]);
    }

    public function respond(RespondQuoteRequest $request, int $quote): RedirectResponse
    {
        $quote = $this->quotes->findOrFail($quote);

        $this->quotes->respond($quote, Auth::user(), $request->validated());

        return redirect('/painel/orcamentos?etapa='.QuoteStatus::Respondido->value.'&pedido='.$quote->id)
            ->with('success', 'Orçamento enviado. Avise a pessoa pelo WhatsApp com um toque.');
    }

    public function refuse(Request $request, int $quote): RedirectResponse
    {
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:1000']]);
        $quote = $this->quotes->findOrFail($quote);

        $this->quotes->refuse($quote, Auth::user(), $data['reply'] ?? null);

        return redirect('/painel/orcamentos?etapa='.QuoteStatus::Recusado->value.'&pedido='.$quote->id)
            ->with('success', 'Pedido recusado.');
    }

    public function confirmDeposit(int $quote): RedirectResponse
    {
        $quote = $this->quotes->findOrFail($quote);

        $this->quotes->confirmDeposit($quote, Auth::user());

        return redirect('/painel/orcamentos?pedido='.$quote->id)
            ->with('success', 'Sinal confirmado. O horário está garantido; avise a pessoa pelo WhatsApp.');
    }

    public function refuseDeposit(int $quote): RedirectResponse
    {
        $quote = $this->quotes->findOrFail($quote);

        $this->quotes->refuseDeposit($quote);

        return redirect('/painel/orcamentos?pedido='.$quote->id)
            ->with('success', 'A pessoa vai ver o aviso para conferir o Pix e enviar de novo.');
    }

    public function sendDraft(StoreDraftRequest $request, int $quote): RedirectResponse
    {
        $quote = $this->quotes->findOrFail($quote);

        $this->quotes->sendDraft($quote, $request->file('attachments', []), $request->validated('draft_note'));

        return redirect('/painel/orcamentos?pedido='.$quote->id)
            ->with('success', 'Rascunho na página da pessoa. Avise pelo WhatsApp com um toque.');
    }

    public function skipDraft(int $quote): RedirectResponse
    {
        $quote = $this->quotes->findOrFail($quote);

        $this->quotes->skipDraft($quote);

        return redirect('/painel/orcamentos?pedido='.$quote->id)->with('success', 'Pedido pronto para a sessão, sem rascunho.');
    }

    public function updateSettings(UpdateQuoteSettingsRequest $request): RedirectResponse
    {
        $this->quotes->updateSettings($this->context->currentOrFail(), $request->validated());

        return back()->with('success', 'Pix e sinal salvos.');
    }

    public function image(int $quote, int $attachment): StreamedResponse
    {
        $file = $this->quotes->attachment($this->quotes->findOrFail($quote), $attachment);

        return Storage::disk(QuoteService::DISK)->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
