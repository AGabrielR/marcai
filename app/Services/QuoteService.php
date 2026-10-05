<?php

namespace App\Services;

use App\Enums\QuoteAttachmentKind;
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
use App\Support\WhatsAppMessage;
use Carbon\CarbonImmutable;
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

        $quote->update([
            'status' => QuoteStatus::Respondido,
            'price' => $data['price'],
            'duration_minutes' => (int) $data['duration_minutes'],
            'sessions' => (int) ($data['sessions'] ?? 1),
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
        if ($quote->status === QuoteStatus::Agendado) {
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
        return in_array($quote->status, [QuoteStatus::Respondido, QuoteStatus::Agendado], true)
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

        $appointment = $this->appointments->book($quote->tenant, [
            'service_id' => $quote->service_id,
            'professional_id' => $quote->professional_id,
            'scheduled_date' => $data['scheduled_date'],
            'start_time' => $data['start_time'],
            'customer_name' => $quote->customer_name,
            'customer_phone' => $quote->customer_phone,
            'notes' => null,
        ], $quote);

        $quote->update(['status' => QuoteStatus::Agendado]);

        return $appointment;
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
        $text = $quote->status === QuoteStatus::Recusado
            ? "Oi, {$first}! Respondi o seu pedido de orçamento em {$quote->tenant->name}: ".$this->statusUrl($quote)
            : "Oi, {$first}! O orçamento que você pediu em {$quote->tenant->name} está pronto. Veja o valor e escolha o horário por aqui: ".$this->statusUrl($quote);

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    public function formatForPanel(QuoteRequest $quote): array
    {
        return [
            'id' => $quote->id,
            'status' => $quote->status->value,
            'status_label' => $quote->status->label(),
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
                ])->values()->all(),
            'status_url' => $this->statusUrl($quote),
            'whatsapp_url' => $quote->status === QuoteStatus::Novo ? null : $this->whatsappLink($quote),
        ];
    }

    public function formatForPublic(QuoteRequest $quote): array
    {
        $tenant = $quote->tenant;
        $answered = in_array($quote->status, [QuoteStatus::Respondido, QuoteStatus::Agendado], true);

        return [
            'code' => $quote->code,
            'status' => $quote->status->value,
            'status_label' => $this->expired($quote) ? 'Orçamento vencido' : $quote->status->publicLabel(),
            'first_name' => Str::of($quote->customer_name)->before(' ')->toString() ?: $quote->customer_name,
            'service' => $quote->service?->name,
            'description' => $quote->description,
            'details' => $this->detailLines($quote),
            'professional' => $quote->professional?->name,
            'price' => $answered ? (float) $quote->price : null,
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

            if (is_string($value) && in_array($value, $question['options'], true)) {
                $result[$question['key']] = $value;
            }
        }

        return $result ?: null;
    }

    protected function detailLines(QuoteRequest $quote): array
    {
        $labels = collect($quote->service?->quote_form?->questions() ?? [])->pluck('label', 'key');

        return collect($quote->details ?? [])
            ->map(fn ($value, $key) => ['label' => $labels[$key] ?? $key, 'value' => $value])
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
            'original_name' => Str::limit($file->getClientOriginalName() ?: 'foto', 120, ''),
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
