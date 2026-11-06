<?php

namespace App\Services;

use Anthropic\Client;
use App\Enums\Weekday;
use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class SetupAssistantService
{
    public const DAILY_LIMIT = 10;

    public const MAX_SERVICES = 40;

    public const COLORS = ['#0D9488', '#0EA5E9', '#6366F1', '#EC4899', '#F59E0B', '#22C55E', '#F43F5E', '#52525B'];

    public function __construct(
        protected ServiceService $services,
        protected BusinessHourService $hours,
    ) {}

    public function enabled(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function read(Tenant $tenant, ?string $text, ?UploadedFile $image): array
    {
        if (! $this->enabled()) {
            throw ValidationException::withMessages(['text' => 'O preenchimento automático não está disponível agora. Cadastre pelo formulário.']);
        }

        $model = $image ? config('services.anthropic.image_model') : config('services.anthropic.text_model');
        $kind = $image ? 'foto' : 'texto';
        $started = microtime(true);

        try {
            $result = $this->request($model, $this->system($tenant), $this->content($text, $image), $image ? 'medium' : 'low');
        } catch (Throwable $exception) {
            Log::channel('ai')->warning('setup.read.failed', [
                'tenant_id' => $tenant->id,
                'model' => $model,
                'kind' => $kind,
                'ms' => (int) ((microtime(true) - $started) * 1000),
                'error' => class_basename($exception),
            ]);

            throw ValidationException::withMessages(['text' => 'Não deu para ler agora. Tente de novo em alguns minutos ou cadastre pelo formulário.']);
        }

        $draft = $this->normalize($result['json'] ?? null);

        Log::channel('ai')->info('setup.read', [
            'tenant_id' => $tenant->id,
            'model' => $model,
            'kind' => $kind,
            'ms' => (int) ((microtime(true) - $started) * 1000),
            'stop_reason' => $result['stop_reason'] ?? null,
            'input_tokens' => $result['input_tokens'] ?? null,
            'output_tokens' => $result['output_tokens'] ?? null,
            'services' => count($draft['services']),
            'hours' => count($draft['days']),
        ]);

        if ($draft['services'] === [] && $draft['days'] === []) {
            throw ValidationException::withMessages(['text' => 'Não encontrei serviços nem horários nesse texto. Escreva o nome, o preço e o tempo de cada um, ou mande uma foto mais nítida da tabela.']);
        }

        return $draft;
    }

    public function apply(Tenant $tenant, array $services, ?array $days): array
    {
        $created = DB::transaction(function () use ($tenant, $services) {
            $order = (int) Service::query()->max('sort_order') + 1;
            $interval = max(5, (int) $tenant->slot_interval_minutes);

            foreach (array_values($services) as $index => $item) {
                $this->services->create([
                    'name' => trim($item['name']),
                    'description' => filled($item['description'] ?? null) ? trim($item['description']) : null,
                    'price' => $item['price'] ?? null,
                    'slots' => min(20, max(1, (int) ceil(((int) ($item['minutes'] ?? $interval)) / $interval))),
                    'color' => self::COLORS[$index % count(self::COLORS)],
                    'active' => true,
                    'sort_order' => $order + $index,
                ]);
            }

            return count($services);
        });

        if ($days !== null) {
            $this->hours->sync($tenant, $days);
        }

        Log::channel('ai')->info('setup.apply', [
            'tenant_id' => $tenant->id,
            'services' => $created,
            'hours' => $days !== null,
        ]);

        return ['services' => $created, 'hours' => $days !== null];
    }

    protected function request(string $model, string $system, array $content, string $effort): array
    {
        $message = (new Client(apiKey: config('services.anthropic.key')))->messages->create(
            model: $model,
            maxTokens: 8000,
            system: $system,
            messages: [['role' => 'user', 'content' => $content]],
            outputConfig: ['effort' => $effort, 'format' => ['type' => 'json_schema', 'schema' => $this->schema()]],
            requestOptions: ['timeout' => 90, 'maxRetries' => 1],
        );

        $json = null;

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = json_decode($block->text, true);
                break;
            }
        }

        return [
            'json' => $json,
            'stop_reason' => is_string($message->stopReason) ? $message->stopReason : $message->stopReason?->value,
            'input_tokens' => $message->usage->inputTokens,
            'output_tokens' => $message->usage->outputTokens,
        ];
    }

    protected function system(Tenant $tenant): string
    {
        $items = $tenant->sellsProducts() ? 'produtos' : 'serviços';

        return implode("\n", [
            "Você ajuda o dono de um pequeno negócio brasileiro ({$tenant->segment}) a cadastrar os {$items} e o horário de funcionamento num sistema de agenda online.",
            'Leia o texto ou a foto que ele mandou e devolva só o que estiver escrito ali. Não invente item, preço, duração nem horário.',
            'Nome: como o cliente vai ler, com a primeira letra maiúscula e sem o preço junto. Descrição: curta, só se o texto disser o que inclui; senão, nula.',
            'Preço em reais como número (R$ 45,90 vira 45.9); "a partir de", "sob consulta" ou sem preço vira nulo.',
            'Duração em minutos (1h vira 60, 1h30 vira 90); sem duração, nula.',
            'Horário: um período por linha, com o dia da semana como número (0 domingo, 1 segunda ... 6 sábado) e as horas em HH:MM de 24 horas. Intervalo de almoço vira dois períodos. "Seg a sex" são os dias 1 a 5. Dia fechado não entra.',
            'Em notes, escreva em português, numa frase curta, o que ficou de fora ou ficou em dúvida; vazio se nada.',
        ]);
    }

    protected function content(?string $text, ?UploadedFile $image): array
    {
        $content = [];

        if ($image) {
            $content[] = [
                'type' => 'image',
                'source' => ['type' => 'base64', 'media_type' => $image->getMimeType(), 'data' => base64_encode((string) file_get_contents($image->getRealPath()))],
            ];
        }

        $content[] = ['type' => 'text', 'text' => filled($text) ? trim($text) : 'Cadastre o que está nesta foto.'];

        return $content;
    }

    protected function schema(): array
    {
        $nullable = fn (string $type) => ['anyOf' => [['type' => $type], ['type' => 'null']]];

        return [
            'type' => 'object',
            'properties' => [
                'services' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'description' => $nullable('string'),
                            'price' => $nullable('number'),
                            'minutes' => $nullable('integer'),
                        ],
                        'required' => ['name', 'description', 'price', 'minutes'],
                        'additionalProperties' => false,
                    ],
                ],
                'hours' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'weekday' => ['type' => 'integer', 'enum' => Weekday::values()],
                            'opens_at' => ['type' => 'string'],
                            'closes_at' => ['type' => 'string'],
                        ],
                        'required' => ['weekday', 'opens_at', 'closes_at'],
                        'additionalProperties' => false,
                    ],
                ],
                'notes' => ['type' => 'string'],
            ],
            'required' => ['services', 'hours', 'notes'],
            'additionalProperties' => false,
        ];
    }

    protected function normalize(mixed $json): array
    {
        $json = is_array($json) ? $json : [];

        $services = collect($json['services'] ?? [])
            ->filter(fn ($item) => is_array($item) && filled($item['name'] ?? null))
            ->map(fn (array $item) => [
                'name' => mb_substr(trim((string) $item['name']), 0, 255),
                'description' => filled($item['description'] ?? null) ? mb_substr(trim((string) $item['description']), 0, 1000) : null,
                'price' => is_numeric($item['price'] ?? null) && $item['price'] >= 0 && $item['price'] <= 999999.99 ? round((float) $item['price'], 2) : null,
                'minutes' => is_numeric($item['minutes'] ?? null) && $item['minutes'] >= 5 && $item['minutes'] <= 600 ? (int) $item['minutes'] : null,
            ])
            ->take(self::MAX_SERVICES)
            ->values()
            ->all();

        $ranges = collect($json['hours'] ?? [])
            ->filter(fn ($range) => is_array($range)
                && in_array($range['weekday'] ?? null, Weekday::values(), true)
                && $this->isTime($range['opens_at'] ?? null)
                && $this->isTime($range['closes_at'] ?? null)
                && $range['closes_at'] > $range['opens_at'])
            ->groupBy('weekday');

        $days = collect(Weekday::cases())
            ->filter(fn (Weekday $day) => $ranges->has($day->value))
            ->map(fn (Weekday $day) => [
                'weekday' => $day->value,
                'label' => $day->label(),
                'active' => true,
                'ranges' => $ranges->get($day->value)
                    ->sortBy('opens_at')
                    ->map(fn (array $range) => ['opens_at' => $range['opens_at'], 'closes_at' => $range['closes_at']])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        return [
            'services' => $services,
            'days' => $days,
            'notes' => mb_substr(trim((string) ($json['notes'] ?? '')), 0, 500),
        ];
    }

    protected function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }
}
