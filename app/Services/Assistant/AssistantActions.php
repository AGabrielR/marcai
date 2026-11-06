<?php

namespace App\Services\Assistant;

use App\Enums\Weekday;
use App\Models\Service;
use App\Models\Tenant;
use App\Services\BusinessHourService;
use App\Services\PlanLimitService;
use App\Services\ProfessionalService;
use App\Services\RecurrenceService;
use App\Services\ServiceService;
use App\Services\TenantService;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssistantActions
{
    public const TYPES = ['examples', 'services', 'hours', 'contact', 'rules', 'team', 'colors', 'appointments'];

    public const COLORS = ['#0D9488', '#0EA5E9', '#6366F1', '#EC4899', '#F59E0B', '#22C55E', '#F43F5E', '#52525B'];

    public function __construct(
        protected ServiceService $services,
        protected BusinessHourService $hours,
        protected TenantService $tenants,
        protected ProfessionalService $professionals,
        protected PlanLimitService $limits,
        protected RecurrenceService $recurrences,
    ) {}

    public function allowed(Tenant $tenant): array
    {
        return $tenant->sellsProducts()
            ? ['examples', 'services', 'hours', 'contact', 'colors']
            : self::TYPES;
    }

    public function schema(): array
    {
        $nullable = fn (string $type) => ['anyOf' => [['type' => $type], ['type' => 'null']]];
        $action = fn (string $type, array $properties) => [
            'type' => 'object',
            'properties' => ['type' => ['type' => 'string', 'enum' => [$type]]] + $properties,
            'required' => array_merge(['type'], array_keys($properties)),
            'additionalProperties' => false,
        ];
        $list = fn (array $properties) => [
            'type' => 'array',
            'items' => ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false],
        ];

        return [
            'anyOf' => [
                $action('examples', ['names' => ['type' => 'array', 'items' => ['type' => 'string']]]),
                $action('services', ['items' => $list([
                    'name' => ['type' => 'string'],
                    'description' => $nullable('string'),
                    'price' => $nullable('number'),
                    'minutes' => $nullable('integer'),
                ])]),
                $action('hours', ['ranges' => $list([
                    'weekday' => ['type' => 'integer', 'enum' => Weekday::values()],
                    'opens_at' => ['type' => 'string'],
                    'closes_at' => ['type' => 'string'],
                ])]),
                $action('contact', ['phone' => $nullable('string'), 'address' => $nullable('string')]),
                $action('rules', [
                    'slot_interval_minutes' => $nullable('integer'),
                    'min_notice_minutes' => $nullable('integer'),
                    'max_advance_days' => $nullable('integer'),
                ]),
                $action('team', ['people' => $list([
                    'name' => ['type' => 'string'],
                    'role' => $nullable('string'),
                    'services' => ['type' => 'array', 'items' => ['type' => 'string']],
                ])]),
                $action('colors', ['primary_color' => ['type' => 'string'], 'secondary_color' => $nullable('string')]),
                $action('appointments', ['items' => $list([
                    'date' => ['type' => 'string'],
                    'time' => ['type' => 'string'],
                    'service' => ['type' => 'string'],
                    'customer_name' => ['type' => 'string'],
                    'customer_phone' => $nullable('string'),
                    'notes' => $nullable('string'),
                ])]),
            ],
        ];
    }

    public function normalize(Tenant $tenant, mixed $actions): array
    {
        $allowed = $this->allowed($tenant);

        return collect(is_array($actions) ? $actions : [])
            ->filter(fn ($action) => is_array($action) && in_array($action['type'] ?? null, $allowed, true))
            ->map(fn (array $action) => $this->normalizeOne($tenant, $action))
            ->filter()
            ->map(fn (array $action) => $action + ['status' => 'pending', 'result' => null])
            ->values()
            ->all();
    }

    protected function normalizeOne(Tenant $tenant, array $action): ?array
    {
        $type = $action['type'];

        $payload = match ($type) {
            'examples' => $this->normalizeExamples($action['names'] ?? []),
            'services' => $this->normalizeServices($action['items'] ?? []),
            'hours' => $this->normalizeHours($action['ranges'] ?? []),
            'contact' => array_filter([
                'phone' => Phone::format($this->text($action['phone'] ?? null, 30)),
                'address' => $this->text($action['address'] ?? null, 255),
            ]),
            'rules' => array_filter([
                'slot_interval_minutes' => $this->between($action['slot_interval_minutes'] ?? null, 5, 240),
                'min_notice_minutes' => $this->between($action['min_notice_minutes'] ?? null, 0, 10080),
                'max_advance_days' => $this->between($action['max_advance_days'] ?? null, 1, 365),
            ], fn ($value) => $value !== null),
            'team' => $this->normalizeTeam($action['people'] ?? []),
            'colors' => $this->normalizeColors($action),
            'appointments' => $this->normalizeAppointments($tenant, $action['items'] ?? []),
        };

        return $payload === [] || $payload === null ? null : ['type' => $type, 'data' => $payload];
    }

    protected function normalizeExamples(array $names): array
    {
        $wanted = collect($names)->filter(fn ($name) => is_string($name))->map(fn ($name) => mb_strtolower(trim($name)))->filter();
        $items = Service::query()->active()->ordered()->get(['id', 'name'])
            ->filter(fn (Service $service) => $wanted->contains(mb_strtolower($service->name)))
            ->map(fn (Service $service) => ['id' => $service->id, 'name' => $service->name])
            ->values()
            ->all();

        return $items === [] ? [] : ['items' => $items];
    }

    protected function normalizeServices(array $items): array
    {
        $items = collect($items)
            ->filter(fn ($item) => is_array($item) && filled($item['name'] ?? null))
            ->map(fn (array $item) => [
                'name' => $this->text($item['name'], 255),
                'description' => $this->text($item['description'] ?? null, 1000),
                'price' => is_numeric($item['price'] ?? null) && $item['price'] >= 0 && $item['price'] <= 999999.99 ? round((float) $item['price'], 2) : null,
                'minutes' => $this->between($item['minutes'] ?? null, 5, 600),
            ])
            ->take(40)
            ->values()
            ->all();

        return $items === [] ? [] : ['items' => $items];
    }

    protected function normalizeHours(array $ranges): array
    {
        $ranges = collect($ranges)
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

        return $days === [] ? [] : ['days' => $days];
    }

    protected function normalizeTeam(array $people): array
    {
        $people = collect($people)
            ->filter(fn ($person) => is_array($person) && filled($person['name'] ?? null))
            ->map(fn (array $person) => [
                'name' => $this->text($person['name'], 255),
                'role' => $this->text($person['role'] ?? null, 100),
                'services' => collect($person['services'] ?? [])->filter(fn ($name) => is_string($name) && filled($name))->map(fn ($name) => $this->text($name, 255))->take(40)->values()->all(),
            ])
            ->take(20)
            ->values()
            ->all();

        return $people === [] ? [] : ['people' => $people];
    }

    protected function normalizeColors(array $action): array
    {
        $hex = fn ($value) => is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? strtoupper($value) : null;
        $primary = $hex($action['primary_color'] ?? null);

        return $primary === null ? [] : array_filter(['primary_color' => $primary, 'secondary_color' => $hex($action['secondary_color'] ?? null)]);
    }

    protected function normalizeAppointments(Tenant $tenant, array $items): array
    {
        $today = CarbonImmutable::now($tenant->timezone ?: config('app.timezone'))->toDateString();
        $services = Service::query()->get(['id', 'name']);

        $items = collect($items)
            ->filter(fn ($item) => is_array($item)
                && filled($item['customer_name'] ?? null)
                && is_string($item['date'] ?? null)
                && preg_match('/^\d{4}-\d{2}-\d{2}$/', $item['date']) === 1
                && strtotime($item['date']) !== false
                && $item['date'] >= $today
                && $this->isTime($item['time'] ?? null))
            ->map(fn (array $item) => [
                'date' => $item['date'],
                'time' => $item['time'],
                'service_id' => $this->matchService($services, (string) ($item['service'] ?? '')),
                'service_label' => $this->text($item['service'] ?? null, 255),
                'customer_name' => $this->text($item['customer_name'], 255),
                'customer_phone' => Phone::format($this->text($item['customer_phone'] ?? null, 30)),
                'notes' => $this->text($item['notes'] ?? null, 500),
            ])
            ->sortBy(fn (array $item) => $item['date'].' '.$item['time'])
            ->take(60)
            ->values()
            ->all();

        return $items === [] ? [] : ['items' => $items];
    }

    protected function matchService($services, string $name): ?int
    {
        $wanted = mb_strtolower(trim($name));

        if ($wanted === '') {
            return null;
        }

        return $services->first(fn (Service $service) => mb_strtolower($service->name) === $wanted)?->id
            ?? $services->first(fn (Service $service) => str_contains(mb_strtolower($service->name), $wanted) || str_contains($wanted, mb_strtolower($service->name)))?->id;
    }

    public function apply(Tenant $tenant, string $type, array $data): string
    {
        return match ($type) {
            'examples' => $this->applyExamples($data['items']),
            'services' => $this->applyServices($tenant, $data['items']),
            'hours' => $this->applyHours($tenant, $data['days']),
            'contact' => $this->applyContact($tenant, $data),
            'rules' => $this->applyRules($tenant, $data),
            'team' => $this->applyTeam($tenant, $data['people']),
            'colors' => $this->applyColors($tenant, $data),
            'appointments' => $this->applyAppointments($tenant, $data['items']),
        };
    }

    protected function applyExamples(array $items): string
    {
        $removed = 0;
        $paused = 0;

        foreach (Service::query()->whereIn('id', array_column($items, 'id'))->get() as $service) {
            if ($service->appointments()->exists()) {
                if ($service->active) {
                    $this->services->toggleActive($service);
                }

                $paused++;

                continue;
            }

            $this->services->delete($service);
            $removed++;
        }

        $total = $removed + $paused;

        return ($total === 1 ? '1 exemplo tirado.' : "{$total} exemplos tirados.")
            .($paused > 0 ? " {$paused} ".($paused === 1 ? 'tinha agendamento e ficou desativado' : 'tinham agendamento e ficaram desativados').', sem sumir do histórico.' : '');
    }

    protected function applyServices(Tenant $tenant, array $items): string
    {
        DB::transaction(function () use ($tenant, $items) {
            $order = (int) Service::query()->max('sort_order') + 1;
            $interval = max(5, (int) $tenant->slot_interval_minutes);

            foreach (array_values($items) as $index => $item) {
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
        });

        return count($items) === 1 ? '1 item cadastrado.' : count($items).' itens cadastrados.';
    }

    protected function applyHours(Tenant $tenant, array $days): string
    {
        $this->hours->sync($tenant, $days);

        return 'Horário de atendimento salvo.';
    }

    protected function applyContact(Tenant $tenant, array $data): string
    {
        $this->tenants->update($tenant, array_filter(array_intersect_key($data, array_flip(['phone', 'address'])), fn ($value) => filled($value)));

        return 'Contato salvo.';
    }

    protected function applyRules(Tenant $tenant, array $data): string
    {
        $this->tenants->update($tenant, array_map('intval', array_filter(array_intersect_key($data, array_flip(['slot_interval_minutes', 'min_notice_minutes', 'max_advance_days'])), fn ($value) => $value !== null && $value !== '')));

        return 'Regras de agendamento salvas.';
    }

    protected function applyTeam(Tenant $tenant, array $people): string
    {
        $services = Service::query()->get(['id', 'name']);
        $created = 0;
        $refused = 0;

        foreach (array_values($people) as $index => $person) {
            if (! $this->limits->canAddProfessional($tenant)) {
                $refused++;

                continue;
            }

            $this->professionals->create([
                'name' => trim($person['name']),
                'role' => filled($person['role'] ?? null) ? trim($person['role']) : null,
                'color' => self::COLORS[$index % count(self::COLORS)],
                'active' => true,
                'service_ids' => collect($person['services'] ?? [])->map(fn ($name) => $this->matchService($services, (string) $name))->filter()->unique()->values()->all(),
            ]);
            $created++;
        }

        if ($created > 0 && ! $tenant->professionals_enabled) {
            $this->tenants->update($tenant, ['professionals_enabled' => true]);
        }

        if ($created === 0) {
            throw ValidationException::withMessages(['data' => 'O seu plano não tem vaga para mais pessoas na equipe.']);
        }

        return ($created === 1 ? '1 pessoa cadastrada na equipe.' : "{$created} pessoas cadastradas na equipe.")
            .($refused > 0 ? " {$refused} ficaram de fora pelo limite do seu plano." : '');
    }

    protected function applyColors(Tenant $tenant, array $data): string
    {
        $this->tenants->updateAppearance($tenant, [
            'primary_color' => $data['primary_color'],
            'secondary_color' => $data['secondary_color'] ?? $tenant->secondary_color,
        ]);

        return 'Cores salvas.';
    }

    protected function applyAppointments(Tenant $tenant, array $items): string
    {
        $created = 0;
        $skipped = [];

        foreach ($items as $item) {
            try {
                $result = $this->recurrences->create($tenant, [
                    'service_id' => (int) $item['service_id'],
                    'scheduled_date' => $item['date'],
                    'start_time' => $item['time'],
                    'customer_name' => trim($item['customer_name']),
                    'customer_phone' => Phone::normalize($item['customer_phone']) ?? $item['customer_phone'],
                    'notes' => $item['notes'] ?? null,
                    'occurrences' => 1,
                ]);
                $created += count($result['created'] ?? []);

                if (($result['created'] ?? []) === []) {
                    $skipped[] = $item;
                }
            } catch (ValidationException) {
                $skipped[] = $item;
            }
        }

        if ($created === 0) {
            throw ValidationException::withMessages(['data' => 'Nenhum horário estava livre. Confira se o horário de atendimento cobre esses dias.']);
        }

        $message = $created === 1 ? '1 agendamento importado.' : "{$created} agendamentos importados.";

        if ($skipped !== []) {
            $list = collect($skipped)->take(5)->map(fn (array $item) => \App\Support\BrazilianDate::date(CarbonImmutable::parse($item['date'])).' às '.$item['time'])->implode(', ');
            $message .= ' Ficaram de fora, por horário ocupado ou fora do expediente: '.$list.(count($skipped) > 5 ? ' e mais '.(count($skipped) - 5) : '').'.';
        }

        return $message;
    }

    protected function text(mixed $value, int $max): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
    }

    protected function between(mixed $value, int $min, int $max): ?int
    {
        return is_numeric($value) && (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
    }

    protected function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }
}
