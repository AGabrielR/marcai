<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\QuoteAttachmentKind;
use App\Enums\QuoteForm;
use App\Enums\QuoteStatus;
use App\Enums\Weekday;
use App\Events\QuoteAlert;
use App\Models\Appointment;
use App\Models\Professional;
use App\Models\QuoteAttachment;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianDate;
use App\Support\DisplayTimezone;
use App\Support\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuoteService
{
    public const VALID_DAYS = 30;

    public const MAX_IMAGES = 4;

    public const MAX_IMAGE_KB = 6144;

    public const DISK = 'local';

    public const DURATIONS = [30, 60, 90, 120, 150, 180, 210, 240, 300, 360, 420, 480];

    public const DEPOSIT_HOURS = [2, 6, 12, 24, 48, 72];

    public const REFUSED_GRACE_HOURS = 2;

    public const MAX_DRAFTS = 4;

    public function __construct(
        protected CustomerService $customers,
        protected AvailabilityService $availability,
        protected AppointmentService $appointments,
    ) {}

    public function query(): Builder
    {
        return QuoteRequest::query()->with(['service', 'professional', 'attachments']);
    }

    public function getAll(?QuoteStatus $status = null): Collection
    {
        return $this->query()
            ->with(['appointments' => fn ($query) => $query->blocking()->orderBy('scheduled_date')->orderBy('start_time')])
            ->when($status, fn ($query) => $query->where('status', $status->value))
            ->latest('id')
            ->limit(200)
            ->get();
    }

    public function findOrFail(int $id): QuoteRequest
    {
        return $this->query()->findOrFail($id);
    }

    public function findByCode(Tenant $tenant, string $code): ?QuoteRequest
    {
        return $this->query()->where('tenant_id', $tenant->id)->where('code', $code)->first();
    }

    public function counts(): array
    {
        $counts = QuoteRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(QuoteStatus::cases())->mapWithKeys(fn (QuoteStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])->all();
    }

    public function quoteServices(Tenant $tenant): Collection
    {
        return Service::query()->where('tenant_id', $tenant->id)->active()->whereNotNull('quote_form')->orderBy('sort_order')->orderBy('name')->get();
    }

    public function create(Tenant $tenant, array $data, array $images = []): QuoteRequest
    {
        $service = Service::query()->where('tenant_id', $tenant->id)->active()->whereNotNull('quote_form')->findOrFail($data['service_id']);
        $professional = $this->professionalFor($tenant, $service, $data['professional_id'] ?? null);
        $stored = [];

        try {
            $quote = DB::transaction(function () use ($tenant, $service, $professional, $data, $images, &$stored) {
                $quote = QuoteRequest::create([
                    'tenant_id' => $tenant->id,
                    'service_id' => $service->id,
                    'professional_id' => $professional?->id,
                    'customer_id' => $this->customers->resolve($tenant, $data['customer_phone'], $data['customer_name'])?->id,
                    'code' => $this->generateCode(),
                    'status' => QuoteStatus::Novo,
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'description' => $data['description'],
                    'details' => $this->details($service, $data['details'] ?? []),
                    'preferred_days' => array_values(array_unique(array_map('intval', $data['preferred_days'] ?? []))) ?: null,
                ]);

                foreach (array_slice($images, 0, self::MAX_IMAGES) as $position => $image) {
                    $stored[] = $this->storeAttachment($quote, $image, QuoteAttachmentKind::Referencia, $position)->path;
                }

                return $quote;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($stored);

            throw $exception;
        }

        QuoteAlert::dispatch($tenant, 'Novo pedido de orçamento', $quote->customer_name.' · '.Str::limit($quote->description, 80), '/painel/orcamentos?pedido='.$quote->id);

        return $quote->load(['service', 'professional', 'attachments']);
    }

    public function respond(QuoteRequest $quote, User $user, array $data): QuoteRequest
    {
        if (! in_array($quote->status, [QuoteStatus::Novo, QuoteStatus::Respondido], true)) {
            throw ValidationException::withMessages(['price' => 'Este pedido já foi agendado ou recusado.']);
        }

        $tenant = $quote->tenant;
        $professional = array_key_exists('professional_id', $data)
            ? $this->professionalFor($tenant, $quote->service, $data['professional_id'])
            : $quote->professional;
        $orders = $tenant->sellsProducts();
        $sessions = $orders ? 1 : max(1, (int) ($data['sessions'] ?? 1));
        $duration = $orders ? max(5, (int) $tenant->slot_interval_minutes) : (int) $data['duration_minutes'];
        $deposit = round((float) ($data['deposit'] ?? 0), 2);

        if ($deposit > 0 && $this->depositRouteFor($tenant, $professional)['mode'] === 'studio' && blank($tenant->pix_key)) {
            throw ValidationException::withMessages(['deposit' => 'Para pedir sinal, cadastre a chave Pix do estúdio em “Pix e sinal”, conecte o Mercado Pago em Configurações ou ligue no profissional o sinal na chave dele.']);
        }

        if ($deposit > round((float) $data['price'] / $sessions, 2)) {
            throw ValidationException::withMessages(['deposit' => $orders ? 'O sinal não pode passar do valor do pedido.' : 'O sinal não pode passar do valor de uma sessão.']);
        }

        $quote->update([
            'status' => QuoteStatus::Respondido,
            'price' => $data['price'],
            'deposit' => $deposit > 0 ? $deposit : null,
            'duration_minutes' => $duration,
            'sessions' => $sessions,
            'needs_draft' => (bool) ($data['needs_draft'] ?? false),
            'professional_id' => $professional?->id,
            'reply' => $data['reply'] ?? null,
            'responded_at' => now(),
            'responded_by_id' => $user->id,
            'valid_until' => CarbonImmutable::now($tenant->timezone)->addDays(self::VALID_DAYS)->toDateString(),
        ]);

        return $quote->refresh();
    }

    public function refuse(QuoteRequest $quote, User $user, ?string $reply): QuoteRequest
    {
        if ($quote->status->scheduled() || $quote->status->holdsDeposit()) {
            throw ValidationException::withMessages(['reply' => 'Este pedido já tem horário marcado. Cancele o agendamento, se for o caso.']);
        }

        $quote->update([
            'status' => QuoteStatus::Recusado,
            'reply' => $reply,
            'responded_at' => now(),
            'responded_by_id' => $user->id,
        ]);

        return $quote->refresh();
    }

    public function bookable(QuoteRequest $quote): bool
    {
        return ($quote->status === QuoteStatus::Respondido || $quote->status->scheduled())
            && $quote->duration_minutes
            && $this->remainingSessions($quote) > 0
            && ! $this->expired($quote);
    }

    public function expired(QuoteRequest $quote): bool
    {
        return $quote->valid_until !== null
            && $quote->valid_until->lt(CarbonImmutable::now($quote->tenant->timezone)->startOfDay())
            && $this->bookedSessions($quote) === 0;
    }

    public function bookedSessions(QuoteRequest $quote): int
    {
        return Appointment::query()->where('quote_request_id', $quote->id)->blocking()->count();
    }

    public function remainingSessions(QuoteRequest $quote): int
    {
        return max(0, (int) ($quote->sessions ?: 1) - $this->bookedSessions($quote));
    }

    public function sessionService(QuoteRequest $quote): Service
    {
        $service = clone $quote->service;
        $interval = max(5, (int) $quote->tenant->slot_interval_minutes);
        $service->slots = max(1, (int) ceil(((int) $quote->duration_minutes) / $interval));
        $service->price = round((float) $quote->price / max(1, (int) ($quote->sessions ?: 1)), 2);

        return $service;
    }

    public function calendar(QuoteRequest $quote): array
    {
        return $this->availability->calendar($quote->tenant, $this->sessionService($quote), null, $quote->professional);
    }

    public function slots(QuoteRequest $quote, string $date): array
    {
        return $this->availability->slotsForService($quote->tenant, $date, $this->sessionService($quote), null, $quote->professional);
    }

    public function book(QuoteRequest $quote, array $data): Appointment
    {
        if (! $this->bookable($quote)) {
            throw ValidationException::withMessages(['start_time' => 'Este orçamento não aceita mais horários. Fale com o estúdio.']);
        }

        $delivery = $this->deliveryFor($quote, $data);

        $appointment = $this->appointments->book($quote->tenant, [
            'service_id' => $quote->service_id,
            'professional_id' => $quote->professional_id,
            'scheduled_date' => $data['scheduled_date'],
            'start_time' => $data['start_time'],
            'customer_name' => $quote->customer_name,
            'customer_phone' => $quote->customer_phone,
            'notes' => null,
        ], $quote);

        if ($delivery) {
            $appointment->update([
                'fulfillment' => $delivery['fulfillment'],
                'delivery_address' => $delivery['address'],
                'delivery_fee' => $delivery['fee'] ?: null,
                'price' => round((float) $appointment->price + $delivery['fee'], 2),
            ]);
        }

        if ($quote->hasDeposit() && ! $quote->deposit_paid_at) {
            $quote->update([
                'status' => QuoteStatus::AguardandoSinal,
                'deposit_due_at' => $this->depositDeadline($quote, $appointment),
                'deposit_sent_at' => null,
                'deposit_refused_at' => null,
            ]);

            return $appointment;
        }

        if ($quote->hasDeposit() && ! Appointment::query()->where('quote_request_id', $quote->id)->blocking()->where('deposit_paid', '>', 0)->exists()) {
            $appointment->update(['deposit_paid' => min((float) $quote->deposit, (float) $appointment->price)]);
        }

        $quote->update(['status' => $this->stageAfterDeposit($quote)]);

        return $appointment;
    }

    protected function deliveryFor(QuoteRequest $quote, array $data): ?array
    {
        $tenant = $quote->tenant;

        if (! $tenant->sellsProducts()) {
            return null;
        }

        $fulfillment = FulfillmentType::tryFrom((int) ($data['fulfillment'] ?? 0)) ?? FulfillmentType::Retirada;

        if ($fulfillment === FulfillmentType::Entrega && ! $tenant->usesDelivery()) {
            throw ValidationException::withMessages(['fulfillment' => 'Este negócio não faz entrega no momento.']);
        }

        if ($fulfillment->requiresAddress() && blank($data['delivery_address'] ?? null)) {
            throw ValidationException::withMessages(['delivery_address' => 'Informe o endereço de entrega.']);
        }

        return [
            'fulfillment' => $fulfillment,
            'address' => $fulfillment->requiresAddress() ? trim((string) $data['delivery_address']) : null,
            'fee' => $fulfillment === FulfillmentType::Entrega ? round((float) ($tenant->delivery_fee ?? 0), 2) : 0.0,
        ];
    }

    public function sendDraft(QuoteRequest $quote, array $files, ?string $note): QuoteRequest
    {
        if (! $quote->status->draftStage()) {
            throw ValidationException::withMessages(['attachments' => 'Este pedido não está na etapa do rascunho.']);
        }

        $previous = $quote->attachments()->where('kind', QuoteAttachmentKind::Rascunho->value)->get();
        $stored = [];

        try {
            DB::transaction(function () use ($quote, $files, $note, &$stored) {
                foreach (array_slice($files, 0, self::MAX_DRAFTS) as $position => $file) {
                    $stored[] = $this->storeAttachment($quote, $file, QuoteAttachmentKind::Rascunho, $position)->path;
                }

                $quote->update([
                    'status' => QuoteStatus::RascunhoEnviado,
                    'draft_note' => filled($note) ? $note : null,
                    'draft_sent_at' => now(),
                    'draft_approved_at' => null,
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($stored);

            throw $exception;
        }

        foreach ($previous as $old) {
            Storage::disk(self::DISK)->delete($old->path);
            $old->forceDelete();
        }

        return $quote->refresh();
    }

    public function skipDraft(QuoteRequest $quote): QuoteRequest
    {
        if (! $quote->status->draftStage()) {
            throw ValidationException::withMessages(['attachments' => 'Este pedido não está na etapa do rascunho.']);
        }

        $quote->update(['status' => QuoteStatus::Agendado, 'needs_draft' => false]);

        return $quote->refresh();
    }

    public function approveDraft(QuoteRequest $quote): QuoteRequest
    {
        if ($quote->status !== QuoteStatus::RascunhoEnviado) {
            throw ValidationException::withMessages(['feedback' => 'Não há rascunho esperando a sua aprovação.']);
        }

        $quote->update(['status' => QuoteStatus::Agendado, 'draft_approved_at' => now()]);

        QuoteAlert::dispatch($quote->tenant, $quote->customer_name.' aprovou o rascunho', 'Tudo pronto para a sessão.', '/painel/orcamentos?pedido='.$quote->id);

        return $quote->refresh();
    }

    public function requestDraftChange(QuoteRequest $quote, string $feedback): QuoteRequest
    {
        if ($quote->status !== QuoteStatus::RascunhoEnviado) {
            throw ValidationException::withMessages(['feedback' => 'Não há rascunho esperando a sua aprovação.']);
        }

        $quote->update([
            'status' => QuoteStatus::FazerRascunho,
            'draft_feedback' => $feedback,
            'draft_feedback_at' => now(),
        ]);

        QuoteAlert::dispatch($quote->tenant, $quote->customer_name.' pediu um ajuste no rascunho', Str::limit($feedback, 90), '/painel/orcamentos?pedido='.$quote->id);

        return $quote->refresh();
    }

    protected function stageAfterDeposit(QuoteRequest $quote): QuoteStatus
    {
        if ($quote->status->draftStage()) {
            return $quote->status;
        }

        return $quote->needs_draft && ! $quote->draft_approved_at ? QuoteStatus::FazerRascunho : QuoteStatus::Agendado;
    }

    public function sendReceipt(QuoteRequest $quote, UploadedFile $file): QuoteAttachment
    {
        if (! $quote->status->holdsDeposit()) {
            throw ValidationException::withMessages(['receipt' => 'Este pedido não está esperando o sinal.']);
        }

        $previous = $quote->attachments()->where('kind', QuoteAttachmentKind::Comprovante->value)->get();
        $attachment = $this->storeAttachment($quote, $file, QuoteAttachmentKind::Comprovante, 0);

        foreach ($previous as $old) {
            Storage::disk(self::DISK)->delete($old->path);
            $old->forceDelete();
        }

        $quote->update([
            'status' => QuoteStatus::ConferirComprovante,
            'deposit_sent_at' => now(),
            'deposit_refused_at' => null,
        ]);

        QuoteAlert::dispatch(
            $quote->tenant,
            $quote->customer_name.' enviou o comprovante',
            'Sinal de '.$this->money((float) $quote->deposit).' · confira no banco e confirme',
            '/painel/orcamentos?pedido='.$quote->id,
        );

        return $attachment;
    }

    public function depositRoute(QuoteRequest $quote): array
    {
        return $this->depositRouteFor($quote->tenant, $quote->professional);
    }

    public function depositRouteFor(Tenant $tenant, ?Professional $professional): array
    {
        if ($professional && $professional->deposit_to_self && filled($professional->pix_key)) {
            return [
                'mode' => 'professional',
                'pix_key' => $professional->pix_key,
                'pix_name' => $professional->pix_name ?: $professional->name,
                'to' => $professional->name,
            ];
        }

        if (app(OnlinePaymentService::class)->connected($tenant)) {
            return [
                'mode' => 'automatic',
                'pix_key' => null,
                'pix_name' => null,
                'to' => $tenant->payment_account_label ? 'o estúdio (Mercado Pago)' : 'o estúdio',
            ];
        }

        return [
            'mode' => 'studio',
            'pix_key' => $tenant->pix_key,
            'pix_name' => $tenant->pix_name,
            'to' => 'o estúdio',
        ];
    }

    public function confirmDeposit(QuoteRequest $quote, ?User $user): QuoteRequest
    {
        if (! $quote->status->holdsDeposit()) {
            throw ValidationException::withMessages(['deposit' => 'Este pedido não está esperando o sinal.']);
        }

        DB::transaction(function () use ($quote, $user) {
            $appointment = Appointment::query()
                ->where('quote_request_id', $quote->id)
                ->blocking()
                ->orderBy('scheduled_date')
                ->orderBy('start_time')
                ->first();

            if ($appointment) {
                $this->appointments->update($appointment, [
                    'status' => $appointment->status === AppointmentStatus::Pendente ? AppointmentStatus::Confirmado : $appointment->status,
                    'deposit_paid' => min((float) $quote->deposit, (float) $appointment->price),
                ]);
            }

            $quote->update([
                'status' => $this->stageAfterDeposit($quote),
                'deposit_paid_at' => now(),
                'deposit_confirmed_by_id' => $user?->id,
                'deposit_due_at' => null,
                'deposit_refused_at' => null,
            ]);
        });

        return $quote->refresh();
    }

    public function refuseDeposit(QuoteRequest $quote): QuoteRequest
    {
        if ($quote->status !== QuoteStatus::ConferirComprovante) {
            throw ValidationException::withMessages(['deposit' => 'Não há comprovante para conferir neste pedido.']);
        }

        $grace = now()->addHours(self::REFUSED_GRACE_HOURS);

        $quote->update([
            'status' => QuoteStatus::AguardandoSinal,
            'deposit_refused_at' => now(),
            'deposit_due_at' => $quote->deposit_due_at && $quote->deposit_due_at->gt($grace) ? $quote->deposit_due_at : $grace,
        ]);

        return $quote->refresh();
    }

    public function expireDeposits(): int
    {
        $quotes = QuoteRequest::query()
            ->withoutGlobalScope('tenant')
            ->with('tenant')
            ->where('status', QuoteStatus::AguardandoSinal->value)
            ->whereNotNull('deposit_due_at')
            ->where('deposit_due_at', '<=', now())
            ->get();

        $expired = 0;

        foreach ($quotes as $quote) {
            app(OnlinePaymentService::class)->refresh($quote);

            if ($quote->status !== QuoteStatus::AguardandoSinal) {
                continue;
            }

            $this->expireDeposit($quote);
            $expired++;
        }

        return $expired;
    }

    public function expireDeposit(QuoteRequest $quote): void
    {
        $released = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('quote_request_id', $quote->id)
            ->blocking()
            ->get();

        foreach ($released as $appointment) {
            $this->appointments->updateStatus($appointment, AppointmentStatus::Cancelado);
        }

        $quote->update([
            'status' => QuoteStatus::Respondido,
            'deposit_due_at' => null,
            'deposit_sent_at' => null,
            'deposit_refused_at' => null,
        ]);

        $first = $released->sortBy(fn (Appointment $appointment) => $appointment->scheduled_date->toDateString().' '.$appointment->start_time)->first();

        QuoteAlert::dispatch(
            $quote->tenant,
            'O sinal de '.$quote->customer_name.' não chegou no prazo',
            $first
                ? 'O horário de '.$first->scheduled_date->format('d/m').' às '.substr((string) $first->start_time, 0, 5).' voltou a ficar livre.'
                : 'O pedido voltou para Respondido.',
            '/painel/orcamentos?pedido='.$quote->id,
        );
    }

    public function updateSettings(Tenant $tenant, array $data): Tenant
    {
        $tenant->update([
            'pix_key' => filled($data['pix_key'] ?? null) ? trim($data['pix_key']) : null,
            'pix_name' => filled($data['pix_name'] ?? null) ? trim($data['pix_name']) : null,
            'quote_deposit_hours' => (int) $data['quote_deposit_hours'],
        ]);

        return $tenant->refresh();
    }

    public function settings(Tenant $tenant): array
    {
        return [
            'pix_key' => $tenant->pix_key,
            'pix_name' => $tenant->pix_name,
            'quote_deposit_hours' => (int) $tenant->quote_deposit_hours,
            'online_connected' => app(OnlinePaymentService::class)->connected($tenant),
            'hours_options' => array_map(fn (int $hours) => ['value' => $hours, 'label' => $hours === 1 ? '1 hora' : $hours.' horas'], self::DEPOSIT_HOURS),
        ];
    }

    protected function depositDeadline(QuoteRequest $quote, Appointment $appointment): CarbonInterface
    {
        $tenant = $quote->tenant;
        $deadline = now()->addHours(max(1, (int) $tenant->quote_deposit_hours));
        $start = CarbonImmutable::parse($appointment->scheduled_date->toDateString().' '.$appointment->start_time, $tenant->timezone)
            ->setTimezone(config('app.timezone'));

        return $start->lt($deadline) && $start->gt(now()) ? $start : $deadline;
    }

    protected function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }

    protected function deadlineLabel(?CarbonInterface $value, string $timezone): ?string
    {
        return $value ? CarbonImmutable::instance($value)->setTimezone($timezone)->format('d/m \à\s H:i') : null;
    }

    protected function files(QuoteRequest $quote, QuoteAttachmentKind $kind, string $prefix): array
    {
        return $quote->attachments
            ->where('kind', $kind)
            ->map(fn (QuoteAttachment $attachment) => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'url' => $prefix.$attachment->id,
            ])->values()->all();
    }

    protected function receipt(QuoteRequest $quote, string $prefix): ?array
    {
        $file = $quote->attachments->firstWhere('kind', QuoteAttachmentKind::Comprovante);

        return $file ? [
            'id' => $file->id,
            'name' => $file->original_name,
            'url' => $prefix.$file->id,
            'is_pdf' => $file->mime === 'application/pdf',
            'sent_at' => BrazilianDate::dateTime($quote->deposit_sent_at),
        ] : null;
    }

    protected function steps(QuoteRequest $quote): array
    {
        if (in_array($quote->status, [QuoteStatus::Novo, QuoteStatus::Recusado], true)) {
            return [];
        }

        $reserved = $quote->status !== QuoteStatus::Respondido;
        $orders = $quote->tenant->sellsProducts();
        $steps = [
            ['label' => 'Pedido enviado', 'state' => 'done'],
            ['label' => 'Orçamento respondido', 'state' => 'done'],
            ['label' => $orders ? ($reserved ? 'Dia da encomenda reservado' : 'Escolher o dia') : ($reserved ? 'Horário reservado' : 'Escolher o horário'), 'state' => $reserved ? 'done' : 'now'],
        ];

        if ($quote->hasDeposit()) {
            $steps[] = match (true) {
                $quote->deposit_paid_at !== null => ['label' => 'Sinal confirmado', 'state' => 'done'],
                $quote->status === QuoteStatus::ConferirComprovante => ['label' => $orders ? 'Sinal em conferência' : 'Sinal em conferência pelo estúdio', 'state' => 'now'],
                $quote->status === QuoteStatus::AguardandoSinal => ['label' => 'Enviar o sinal', 'state' => 'now'],
                default => ['label' => 'Sinal', 'state' => 'next'],
            };
        }

        if ($quote->needs_draft || $quote->draft_approved_at) {
            $steps[] = match (true) {
                $quote->draft_approved_at !== null && ! $quote->status->draftStage() => ['label' => 'Rascunho aprovado', 'state' => 'done'],
                $quote->status === QuoteStatus::RascunhoEnviado => ['label' => 'Aprovar o rascunho', 'state' => 'now'],
                $quote->status === QuoteStatus::FazerRascunho => ['label' => 'Rascunho em preparo pelo estúdio', 'state' => 'now'],
                default => ['label' => 'Rascunho do desenho', 'state' => 'next'],
            };
        }

        $steps[] = ['label' => $orders ? 'Encomenda confirmada' : 'Tudo pronto para a sessão', 'state' => $quote->status === QuoteStatus::Agendado ? 'done' : 'next'];

        return $steps;
    }

    public function attachment(QuoteRequest $quote, int $id): QuoteAttachment
    {
        return $quote->attachments()->whereKey($id)->firstOrFail();
    }

    public function statusUrl(QuoteRequest $quote): string
    {
        return rtrim($quote->tenant->url, '/').'/orcamento/'.$quote->code;
    }

    public function whatsappLink(QuoteRequest $quote): ?string
    {
        $phone = WhatsAppMessage::normalizePhone($quote->customer_phone);

        if (! $phone) {
            return null;
        }

        $first = Str::of($quote->customer_name)->before(' ')->toString() ?: $quote->customer_name;
        $name = $quote->tenant->name;
        $url = $this->statusUrl($quote);

        if ($quote->tenant->sellsProducts()) {
            $text = match (true) {
                $quote->status === QuoteStatus::Recusado => "Oi, {$first}! Respondi o seu pedido de orçamento em {$name}: {$url}",
                $quote->status === QuoteStatus::AguardandoSinal => "Oi, {$first}! Sua encomenda em {$name} está reservada. Para garantir, ".($this->depositRoute($quote)['mode'] === 'automatic' ? 'pague' : 'mande').' o sinal de '.$this->money((float) $quote->deposit).' pelo Pix até '.$this->deadlineLabel($quote->deposit_due_at, $quote->tenant->timezone).($this->depositRoute($quote)['mode'] === 'automatic' ? ' por aqui, que a confirmação é na hora' : ' e envie o comprovante por aqui').": {$url}",
                $quote->status === QuoteStatus::RascunhoEnviado => "Oi, {$first}! Preparei o esboço da sua encomenda. Dá uma olhada e me diz se aprova: {$url}",
                $quote->status->scheduled() && $quote->deposit_paid_at !== null => "Oi, {$first}! Recebi o seu sinal de ".$this->money((float) $quote->deposit).". Sua encomenda em {$name} está confirmada. Os detalhes ficam aqui: {$url}",
                $quote->status->scheduled() || $quote->status === QuoteStatus::ConferirComprovante => "Oi, {$first}! Sua encomenda em {$name} está marcada. Os detalhes ficam aqui: {$url}",
                default => "Oi, {$first}! O orçamento que você pediu em {$name} está pronto. Veja o valor e escolha o dia por aqui: {$url}",
            };

            return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
        }

        $text = match (true) {
            $quote->status === QuoteStatus::Recusado => "Oi, {$first}! Respondi o seu pedido de orçamento em {$name}: {$url}",
            $quote->status === QuoteStatus::AguardandoSinal => ($this->depositRoute($quote)['mode'] === 'automatic'
                ? "Oi, {$first}! Seu horário em {$name} está reservado. Para garantir, pague o sinal de ".$this->money((float) $quote->deposit).' pelo Pix até '.$this->deadlineLabel($quote->deposit_due_at, $quote->tenant->timezone)." por aqui, que a confirmação é na hora: {$url}"
                : "Oi, {$first}! Seu horário em {$name} está reservado. Para garantir, mande o sinal de ".$this->money((float) $quote->deposit).' pelo Pix até '.$this->deadlineLabel($quote->deposit_due_at, $quote->tenant->timezone)." e envie o comprovante por aqui: {$url}"),
            $quote->status === QuoteStatus::RascunhoEnviado => "Oi, {$first}! O rascunho do seu desenho está pronto. Dá uma olhada e me diz se aprova: {$url}",
            $quote->status->scheduled() && $quote->deposit_paid_at !== null => "Oi, {$first}! Recebi o seu sinal de ".$this->money((float) $quote->deposit).". Seu horário em {$name} está confirmado. Os detalhes ficam aqui: {$url}",
            $quote->status->scheduled() || $quote->status === QuoteStatus::ConferirComprovante => "Oi, {$first}! Seu horário em {$name} está marcado. Os detalhes ficam aqui: {$url}",
            default => "Oi, {$first}! O orçamento que você pediu em {$name} está pronto. Veja o valor e escolha o horário por aqui: {$url}",
        };

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    public function formatForPanel(QuoteRequest $quote): array
    {
        return [
            'id' => $quote->id,
            'status' => $quote->status->value,
            'status_label' => $quote->status->labelFor((bool) $quote->tenant?->sellsProducts()),
            'status_color' => $quote->status->color(),
            'customer_name' => $quote->customer_name,
            'customer_phone' => $quote->customer_phone,
            'description' => $quote->description,
            'details' => $this->detailLines($quote),
            'preferred_days' => $this->dayNames($quote->preferred_days ?? []),
            'service' => $quote->service?->name,
            'professional_id' => $quote->professional_id,
            'professional' => $quote->professional?->name,
            'price' => $quote->price !== null ? (float) $quote->price : null,
            'deposit' => $quote->deposit !== null ? (float) $quote->deposit : null,
            'deposit_due' => $this->deadlineLabel($quote->deposit_due_at, DisplayTimezone::current()),
            'deposit_paid_at' => BrazilianDate::dateTime($quote->deposit_paid_at),
            'deposit_refused_at' => BrazilianDate::dateTime($quote->deposit_refused_at),
            'deposit_route' => $quote->hasDeposit() ? $this->depositRoute($quote) : null,
            'deposit_online' => $quote->hasDeposit() ? app(OnlinePaymentService::class)->forQuote($quote) : null,
            'receipt' => $this->receipt($quote, '/painel/orcamentos/'.$quote->id.'/fotos/'),
            'needs_draft' => (bool) $quote->needs_draft,
            'draft_default' => $quote->service?->quote_form === QuoteForm::Tatuagem,
            'drafts' => $this->files($quote, QuoteAttachmentKind::Rascunho, '/painel/orcamentos/'.$quote->id.'/fotos/'),
            'draft_note' => $quote->draft_note,
            'draft_sent_at' => BrazilianDate::dateTime($quote->draft_sent_at),
            'draft_feedback' => $quote->draft_feedback,
            'draft_feedback_at' => BrazilianDate::dateTime($quote->draft_feedback_at),
            'draft_approved_at' => BrazilianDate::dateTime($quote->draft_approved_at),
            'duration_minutes' => $quote->duration_minutes,
            'sessions' => $quote->sessions,
            'reply' => $quote->reply,
            'created_at' => BrazilianDate::dateTime($quote->created_at),
            'responded_at' => BrazilianDate::dateTime($quote->responded_at),
            'valid_until' => BrazilianDate::date($quote->valid_until),
            'booked' => $this->bookedSessions($quote),
            'images' => $quote->attachments
                ->where('kind', QuoteAttachmentKind::Referencia)
                ->map(fn (QuoteAttachment $attachment) => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'url' => '/painel/orcamentos/'.$quote->id.'/fotos/'.$attachment->id,
                ])->values()->all(),
            'appointments' => Appointment::query()->where('quote_request_id', $quote->id)->orderBy('scheduled_date')->orderBy('start_time')->get()
                ->map(fn (Appointment $appointment) => [
                    'id' => $appointment->id,
                    'when' => BrazilianDate::date($appointment->scheduled_date).' às '.substr((string) $appointment->start_time, 0, 5).' – '.substr((string) $appointment->end_time, 0, 5),
                    'status' => $appointment->status->label(),
                    'fulfillment' => $appointment->fulfillment?->label(),
                    'delivery_address' => $appointment->delivery_address,
                ])->values()->all(),
            'status_url' => $this->statusUrl($quote),
            'whatsapp_url' => $quote->status === QuoteStatus::Novo ? null : $this->whatsappLink($quote),
        ];
    }

    public function formatForPublic(QuoteRequest $quote): array
    {
        $tenant = $quote->tenant;
        $answered = $quote->status === QuoteStatus::Respondido || $quote->status->scheduled() || $quote->status->holdsDeposit();
        $draftVisible = $quote->status === QuoteStatus::RascunhoEnviado || ($quote->draft_approved_at !== null && $quote->status === QuoteStatus::Agendado);
        $waiting = $quote->status->holdsDeposit();
        $route = $waiting ? $this->depositRoute($quote) : null;

        return [
            'code' => $quote->code,
            'is_order' => $tenant->sellsProducts(),
            'business' => $tenant->name,
            'delivery' => $tenant->usesDelivery() ? ['fee' => round((float) ($tenant->delivery_fee ?? 0), 2)] : null,
            'status' => $quote->status->value,
            'status_label' => $this->expired($quote) ? 'Orçamento vencido' : $quote->status->publicLabel(),
            'first_name' => Str::of($quote->customer_name)->before(' ')->toString() ?: $quote->customer_name,
            'service' => $quote->service?->name,
            'description' => $quote->description,
            'details' => $this->detailLines($quote),
            'professional' => $quote->professional?->name,
            'price' => $answered ? (float) $quote->price : null,
            'deposit' => $answered && $quote->hasDeposit() ? (float) $quote->deposit : null,
            'deposit_hours' => $answered && $quote->hasDeposit() ? (int) $tenant->quote_deposit_hours : null,
            'deposit_due' => $waiting ? $this->deadlineLabel($quote->deposit_due_at, DisplayTimezone::current()) : null,
            'deposit_refused' => $quote->status === QuoteStatus::AguardandoSinal && $quote->deposit_refused_at !== null,
            'deposit_paid' => $quote->deposit_paid_at !== null,
            'deposit_mode' => $waiting ? $route['mode'] : null,
            'deposit_due_at' => $waiting ? $quote->deposit_due_at?->toIso8601String() : null,
            'deposit_payment' => $waiting && $route['mode'] === 'automatic' ? app(OnlinePaymentService::class)->quoteState($quote) : null,
            'pix_key' => $waiting ? $route['pix_key'] : null,
            'pix_name' => $waiting ? $route['pix_name'] : null,
            'pix_owner' => $waiting ? $route['to'] : null,
            'receipt' => $waiting ? $this->receipt($quote, '/orcamento/'.$quote->code.'/fotos/') : null,
            'steps' => $this->steps($quote),
            'drafts' => $draftVisible ? $this->files($quote, QuoteAttachmentKind::Rascunho, '/orcamento/'.$quote->code.'/fotos/') : [],
            'draft_note' => $draftVisible ? $quote->draft_note : null,
            'draft_approved' => $quote->draft_approved_at !== null && $quote->status === QuoteStatus::Agendado,
            'draft_feedback' => $quote->status === QuoteStatus::FazerRascunho ? $quote->draft_feedback : null,
            'duration_minutes' => $answered ? $quote->duration_minutes : null,
            'duration_label' => $answered ? $this->durationLabel((int) $quote->duration_minutes) : null,
            'sessions' => $answered ? $quote->sessions : null,
            'reply' => $quote->status === QuoteStatus::Novo ? null : $quote->reply,
            'created_at' => BrazilianDate::dateTime($quote->created_at),
            'responded_at' => BrazilianDate::dateTime($quote->responded_at),
            'valid_until' => BrazilianDate::date($quote->valid_until),
            'expired' => $this->expired($quote),
            'bookable' => $this->bookable($quote),
            'remaining' => $answered ? $this->remainingSessions($quote) : 0,
            'images' => $quote->attachments
                ->where('kind', QuoteAttachmentKind::Referencia)
                ->map(fn (QuoteAttachment $attachment) => [
                    'id' => $attachment->id,
                    'name' => $attachment->original_name,
                    'url' => '/orcamento/'.$quote->code.'/fotos/'.$attachment->id,
                ])->values()->all(),
            'appointments' => Appointment::query()->where('quote_request_id', $quote->id)->blocking()->orderBy('scheduled_date')->orderBy('start_time')->get()
                ->map(fn (Appointment $appointment) => [
                    'code' => $appointment->code,
                    'when' => BrazilianDate::date($appointment->scheduled_date).', das '.substr((string) $appointment->start_time, 0, 5).' às '.substr((string) $appointment->end_time, 0, 5),
                    'fulfillment' => $appointment->fulfillment?->label(),
                    'delivery_address' => $appointment->delivery_address,
                    'price' => (float) $appointment->price,
                ])->values()->all(),
            'contact_url' => WhatsAppMessage::normalizePhone($tenant->phone)
                ? 'https://wa.me/'.WhatsAppMessage::normalizePhone($tenant->phone).'?text='.rawurlencode('Oi! Tenho uma dúvida sobre o meu pedido de orçamento ('.$quote->code.').')
                : null,
        ];
    }

    public function durationLabel(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => $rest.' min',
            $rest === 0 => $hours === 1 ? '1 hora' : $hours.' horas',
            default => $hours.'h'.str_pad((string) $rest, 2, '0', STR_PAD_LEFT),
        };
    }

    public function durationOptions(): array
    {
        return array_map(fn (int $minutes) => ['value' => $minutes, 'label' => $this->durationLabel($minutes)], self::DURATIONS);
    }

    protected function professionalFor(Tenant $tenant, Service $service, mixed $id): ?Professional
    {
        if (! $tenant->usesProfessionals() || empty($id)) {
            return null;
        }

        $professional = Professional::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->forService($service->id)
            ->find((int) $id);

        if (! $professional) {
            throw ValidationException::withMessages(['professional_id' => 'Escolha um profissional que faz este serviço.']);
        }

        return $professional;
    }

    protected function details(Service $service, array $details): ?array
    {
        $result = [];

        foreach ($service->quote_form?->questions() ?? [] as $question) {
            $value = $details[$question['key']] ?? null;

            if (! is_string($value)) {
                continue;
            }

            if (($question['type'] ?? null) === 'date') {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false) {
                    $result[$question['key']] = $value;
                }

                continue;
            }

            if (in_array($value, $question['options'], true)) {
                $result[$question['key']] = $value;
            }
        }

        return $result ?: null;
    }

    public function detailLines(QuoteRequest $quote): array
    {
        $questions = collect($quote->service?->quote_form?->questions() ?? [])->keyBy('key');

        $details = $quote->details ?? [];
        $ordered = $questions->keys()->filter(fn ($key) => array_key_exists($key, $details))->mapWithKeys(fn ($key) => [$key => $details[$key]])->all() + $details;

        return collect($ordered)
            ->map(fn ($value, $key) => [
                'label' => $questions[$key]['label'] ?? $key,
                'value' => ($questions[$key]['type'] ?? null) === 'date' ? BrazilianDate::date(CarbonImmutable::parse($value)) : $value,
            ])
            ->values()
            ->all();
    }

    protected function dayNames(array $days): array
    {
        return collect($days)->map(fn ($day) => Weekday::tryFrom((int) $day)?->label())->filter()->values()->all();
    }

    protected function storeAttachment(QuoteRequest $quote, UploadedFile $file, QuoteAttachmentKind $kind, int $position): QuoteAttachment
    {
        $path = $file->store('quotes/'.$quote->id, self::DISK);

        return $quote->attachments()->create([
            'kind' => $kind,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName() ?: ($kind === QuoteAttachmentKind::Referencia ? 'foto' : strtolower($kind->label())), 120, ''),
            'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'position' => $position,
        ]);
    }

    protected function generateCode(): string
    {
        do {
            $code = Str::lower(Str::random(16));
        } while (QuoteRequest::withoutGlobalScope('tenant')->withTrashed()->where('code', $code)->exists());

        return $code;
    }
}
