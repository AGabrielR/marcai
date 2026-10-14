<?php

namespace App\Http\Controllers\PublicSite;

use App\Enums\Weekday;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quote\BookQuoteRequest;
use App\Http\Requests\Quote\DraftFeedbackRequest;
use App\Http\Requests\Quote\StoreQuoteRequest;
use App\Http\Requests\Quote\StoreReceiptRequest;
use App\Models\Professional;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Services\QuoteService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected QuoteService $quotes,
    ) {}

    public function create(Request $request): Response
    {
        $tenant = $this->context->currentOrFail();
        $services = $this->quotes->quoteServices($tenant);

        abort_if($services->isEmpty(), 404);

        $team = $tenant->usesProfessionals()
            ? Professional::query()->active()->with('services:id')->orderBy('name')->get()
            : collect();

        return Inertia::render('PublicSite/QuoteRequest', [
            'services' => $services->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'image_url' => $service->image_url,
                'questions' => $service->quote_form->questions(),
                'placeholder' => $service->quote_form->ideaPlaceholder(),
                'professionals' => $team
                    ->filter(fn (Professional $professional) => $professional->services->isEmpty() || $professional->services->contains('id', $service->id))
                    ->map(fn (Professional $professional) => ['id' => $professional->id, 'name' => $professional->name])
                    ->values(),
            ])->values(),
            'selectedService' => $services->contains('id', $request->integer('servico')) ? $request->integer('servico') : $services->first()->id,
            'selectedProfessional' => $request->integer('profissional') ?: null,
            'weekdays' => collect(Weekday::cases())->map(fn (Weekday $day) => ['value' => $day->value, 'label' => mb_substr($day->label(), 0, 3)])->values(),
            'maxImages' => QuoteService::MAX_IMAGES,
            'isOrder' => $tenant->sellsProducts(),
            'minDate' => now($tenant->timezone)->toDateString(),
        ]);
    }

    public function store(StoreQuoteRequest $request): RedirectResponse
    {
        $tenant = $this->context->currentOrFail();

        $quote = $this->quotes->create($tenant, $request->safe()->except(['images', 'website']), $request->file('images', []));

        return redirect('/orcamento/'.$quote->code)->with('success', 'Pedido enviado! Você acompanha a resposta por esta página.');
    }

    public function show(string $code): Response
    {
        $quote = $this->find($code);

        return Inertia::render('PublicSite/Quote', [
            'quote' => $this->quotes->formatForPublic($quote),
            'calendar' => $this->quotes->bookable($quote) ? $this->quotes->calendar($quote) : [],
        ]);
    }

    public function availability(Request $request, string $code): JsonResponse
    {
        $quote = $this->find($code);
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json([
            'date' => $request->string('date')->toString(),
            'slots' => $this->quotes->bookable($quote) ? $this->quotes->slots($quote, $request->string('date')->toString()) : [],
        ]);
    }

    public function book(BookQuoteRequest $request, string $code): RedirectResponse
    {
        $quote = $this->find($code);

        $this->quotes->book($quote, $request->validated());

        return redirect('/orcamento/'.$quote->code)->with('success', $quote->tenant->sellsProducts() ? 'Encomenda marcada!' : 'Horário marcado!');
    }

    public function receipt(StoreReceiptRequest $request, string $code): RedirectResponse
    {
        $quote = $this->find($code);

        $this->quotes->sendReceipt($quote, $request->file('receipt'));

        return redirect('/orcamento/'.$quote->code)->with('success', 'Comprovante enviado! '.$quote->tenant->name.' já foi avisado.');
    }

    public function approveDraft(string $code): RedirectResponse
    {
        $quote = $this->find($code);

        $this->quotes->approveDraft($quote);

        return redirect('/orcamento/'.$quote->code)->with('success', 'Rascunho aprovado! O estúdio foi avisado.');
    }

    public function requestDraftChange(DraftFeedbackRequest $request, string $code): RedirectResponse
    {
        $quote = $this->find($code);

        $this->quotes->requestDraftChange($quote, $request->validated('feedback'));

        return redirect('/orcamento/'.$quote->code)->with('success', 'Pedido de ajuste enviado. O estúdio vai mandar uma nova versão.');
    }

    public function image(string $code, int $attachment): StreamedResponse
    {
        $file = $this->quotes->attachment($this->find($code), $attachment);

        return Storage::disk(QuoteService::DISK)->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    protected function find(string $code): QuoteRequest
    {
        $quote = $this->quotes->findByCode($this->context->currentOrFail(), $code);

        abort_unless($quote, 404);

        return $quote;
    }
}
