<?php

namespace App\Services;

use App\Enums\AuditActor;
use App\Enums\AuditEvent;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Support\AuditRules;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

class AuditService
{
    public const RETENTION_MONTHS = 12;

    public const MAX_FIELDS = 40;

    public const PERIODS = [
        'hoje' => 'Hoje',
        '7' => 'Últimos 7 dias',
        '30' => 'Últimos 30 dias',
        '90' => 'Últimos 90 dias',
        'tudo' => 'Últimos 12 meses',
    ];

    public const SCOPES = [
        'clientes' => 'Clientes e administração',
        'demos' => 'Páginas de demonstração',
        'tudo' => 'Tudo',
    ];

    public const STATUSES = [
        'ativos' => 'Só negócios ativos',
        'inativos' => 'Só negócios inativos',
    ];

    public const COMMANDS = [
        'appointments:remind' => 'lembrete de atendimento',
        'clube:mensalidades' => 'mensalidades das assinaturas',
        'clube:pedidos-fixos' => 'pedidos fixos das assinaturas',
        'payments:alert' => 'aviso de pagamento em aberto',
        'marcai:purgar' => 'exclusão definitiva depois de 90 dias',
        'marcai:demos-vencidas' => 'páginas de demonstração vencidas',
        'marcai:repasses' => 'fechamento dos repasses',
        'marcai:orcamentos-sinal' => 'prazo do sinal do orçamento',
        'marcai:telegram' => 'alertas do sistema',
        'migrate' => 'atualização do sistema',
        'tinker' => 'ajuste manual pelo servidor',
    ];

    protected static bool $enabled = true;

    protected static bool $recording = false;

    protected static ?string $job = null;

    protected static array $commands = [];

    public static function disable(): void
    {
        self::$enabled = false;
    }

    public static function enable(): void
    {
        self::$enabled = true;
    }

    public static function startJob(?string $name): void
    {
        self::$job = $name ? class_basename($name) : null;
    }

    public static function endJob(): void
    {
        self::$job = null;
    }

    public static function startCommand(?string $name): void
    {
        self::$commands[] = $name;
    }

    public static function endCommand(): void
    {
        array_pop(self::$commands);
    }

    public function handle(string $event, Model $model): void
    {
        if (! self::$enabled || self::$recording || ! AuditRules::audits($model)) {
            return;
        }

        self::$recording = true;

        try {
            $this->record($event, $model);
        } catch (Throwable $exception) {
            Log::warning('não foi possível gravar a auditoria', ['model' => $model::class, 'event' => $event, 'error' => $exception->getMessage()]);
        } finally {
            self::$recording = false;
        }
    }

    protected function record(string $event, Model $model): void
    {
        $softDeletes = method_exists($model, 'isForceDeleting');

        [$type, $changes] = match ($event) {
            'created' => [AuditEvent::Criou, $this->snapshot($model)],
            'updated' => [AuditEvent::Alterou, $this->changes($model)],
            'deleted' => [$softDeletes && ! $model->isForceDeleting() ? AuditEvent::Removeu : AuditEvent::ApagouDeVez, null],
            'restored' => [AuditEvent::Restaurou, null],
            default => [null, null],
        };

        if ($type === null || ($type === AuditEvent::Alterou && $changes === [])) {
            return;
        }

        [$actor, $actorId, $actorName, $source, $ip] = $this->actor();

        DB::table('audit_logs')->insert([
            'tenant_id' => $this->tenantId($model),
            'auditable_type' => AuditRules::type($model),
            'auditable_id' => (int) $model->getKey(),
            'auditable_label' => Str::limit(AuditRules::label($model), 157),
            'event' => $type->value,
            'actor_type' => $actor->value,
            'actor_id' => $actorId,
            'actor_name' => $actorName !== null ? Str::limit($actorName, 117) : null,
            'source' => $source !== null ? Str::limit($source, 117) : null,
            'changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null,
            'ip' => $ip,
            'created_at' => now(),
        ]);
    }

    protected function snapshot(Model $model): array
    {
        return collect($model->getAttributes())
            ->keys()
            ->reject(fn (string $field) => in_array($field, AuditRules::IGNORED, true))
            ->reject(fn (string $field) => $model->getAttributes()[$field] === null || $model->getAttributes()[$field] === '')
            ->take(self::MAX_FIELDS)
            ->map(fn (string $field) => ['field' => $field, 'old' => null, 'new' => AuditRules::mask($model, $field) ?? $this->display($model, $field, $model->getAttribute($field))])
            ->values()
            ->all();
    }

    protected function changes(Model $model): array
    {
        return collect(array_keys($model->getChanges()))
            ->reject(fn (string $field) => in_array($field, AuditRules::IGNORED, true))
            ->take(self::MAX_FIELDS)
            ->map(function (string $field) use ($model) {
                $mask = AuditRules::mask($model, $field);

                return $mask !== null
                    ? ['field' => $field, 'old' => null, 'new' => $mask, 'masked' => true]
                    : ['field' => $field, 'old' => $this->display($model, $field, $model->getOriginal($field)), 'new' => $this->display($model, $field, $model->getAttribute($field))];
            })
            ->values()
            ->all();
    }

    protected function display(Model $model, string $field, mixed $value): ?string
    {
        $cast = $model->getCasts()[$field] ?? null;

        if (str_ends_with($field, '_id') && is_numeric($value) && ($related = $this->related($model, $field, (int) $value))) {
            return $related;
        }

        return match (true) {
            $value === null || $value === '' => null,
            $value instanceof BackedEnum && method_exists($value, 'label') => $value->label(),
            $value instanceof UnitEnum => $value->name,
            is_bool($value) => $value ? 'Sim' : 'Não',
            $value instanceof CarbonInterface => in_array($cast, ['date', 'immutable_date'], true) ? BrazilianDate::date($value) : BrazilianDate::dateTime($value),
            is_array($value) || is_object($value) => Str::limit((string) json_encode($value, JSON_UNESCAPED_UNICODE), 200),
            default => Str::limit((string) $value, 200),
        };
    }

    protected function related(Model $model, string $field, int $id): ?string
    {
        $relation = Str::camel(Str::beforeLast($field, '_id'));

        if (! method_exists($model, $relation)) {
            return null;
        }

        try {
            $query = $model->{$relation}();

            if (! $query instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo) {
                return null;
            }

            $related = $query->getRelated()->newQueryWithoutScopes()->find($id);

            return $related ? AuditRules::label($related) : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected function actor(): array
    {
        $request = app()->bound('request') ? app('request') : null;
        $route = $request?->route();
        $user = Auth::user();
        $impersonator = $request && $request->hasSession() ? $request->session()->get('impersonator') : null;
        $source = $route ? ($route->getName() ?? $request->path()) : null;
        $ip = $route ? $request->ip() : null;

        return match (true) {
            $user !== null && is_array($impersonator) => [AuditActor::Suporte, $impersonator['id'] ?? null, $impersonator['name'] ?? null, $source, $ip],
            $user !== null => [AuditActor::Pessoa, $user->getKey(), $user->name, $source, $ip],
            self::$job !== null => [AuditActor::Automatico, null, null, self::$job, null],
            $route !== null => [AuditActor::Site, null, null, $source, $ip],
            default => [AuditActor::Automatico, null, null, $this->command(), null],
        };
    }

    protected function command(): ?string
    {
        $argv = $_SERVER['argv'] ?? [];

        return end(self::$commands) ?: (isset($argv[1]) ? (string) $argv[1] : null);
    }

    protected function tenantId(Model $model): ?int
    {
        if ($model instanceof Tenant) {
            return (int) $model->getKey();
        }

        if (array_key_exists('tenant_id', $model->getAttributes())) {
            return $model->getAttribute('tenant_id') !== null ? (int) $model->getAttribute('tenant_id') : null;
        }

        return app(TenantContext::class)->current()?->id;
    }

    public function search(array $filters, ?Tenant $tenant = null): LengthAwarePaginator
    {
        $period = $filters['periodo'] ?? '7';
        $search = trim((string) ($filters['quem'] ?? ''));
        $types = $tenant ? AuditRules::OWNER_TYPES : array_keys(AuditRules::TYPES);

        return AuditLog::query()
            ->with(['tenant:id,name,mode,deleted_at', 'actor:id,name,tenant_id,deleted_at'])
            ->when($tenant, fn ($query) => $query->where('tenant_id', $tenant->id)->whereIn('auditable_type', $types))
            ->when(! $tenant && ! empty($filters['negocio']), fn ($query) => $filters['negocio'] === 'plataforma'
                ? $query->whereNull('tenant_id')
                : $query->where('tenant_id', (int) $filters['negocio']))
            ->when(! $tenant && ! $this->specificBusiness($filters), fn ($query) => $this->scoped($query, $filters['escopo'] ?? 'clientes'))
            ->when(! $tenant && ! $this->specificBusiness($filters) && isset(self::STATUSES[$filters['situacao'] ?? '']), fn ($query) => $this->byStatus($query, $filters['situacao']))
            ->when(! empty($filters['recurso']) && in_array($filters['recurso'], $types, true), fn ($query) => $query->where('auditable_type', $filters['recurso']))
            ->when(isset($filters['acao']) && AuditEvent::tryFrom((int) $filters['acao']), fn ($query) => $query->where('event', (int) $filters['acao']))
            ->when(isset($filters['origem']) && AuditActor::tryFrom((int) $filters['origem']), fn ($query) => $query->where('actor_type', (int) $filters['origem']))
            ->when($search !== '', fn ($query) => $query->where('actor_name', 'like', "%{$search}%"))
            ->where('created_at', '>=', $this->since($period))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AuditLog $log) => $this->format($log, $tenant));
    }

    protected function specificBusiness(array $filters): bool
    {
        return ! empty($filters['negocio']) && $filters['negocio'] !== 'plataforma';
    }

    protected function byStatus($query, string $status)
    {
        $ids = Tenant::withTrashed()
            ->when($status === 'ativos', fn ($tenants) => $tenants->where('active', true)->whereNull('deleted_at'))
            ->when($status === 'inativos', fn ($tenants) => $tenants->where(fn ($inner) => $inner->where('active', false)->orWhereNotNull('deleted_at')))
            ->select('id');

        return $query->whereIn('tenant_id', $ids);
    }

    protected function scoped($query, string $scope)
    {
        $pages = Tenant::withTrashed()->whereNotNull('demo_expires_on')->select('id');

        return match ($scope) {
            'tudo' => $query,
            'demos' => $query->whereIn('tenant_id', $pages),
            default => $query->where(fn ($inner) => $inner->whereNull('tenant_id')->orWhereNotIn('tenant_id', $pages)),
        };
    }

    public function format(AuditLog $log, ?Tenant $viewer = null): array
    {
        $products = (bool) $log->tenant?->sellsProducts();

        return [
            'id' => $log->id,
            'when' => BrazilianDate::dateTime($log->created_at),
            'event' => $log->event->label(),
            'event_color' => $log->event->color(),
            'actor' => $this->actorLabel($log, $viewer),
            'origin' => $log->actor_type->value,
            'source' => $this->sourceLabel($log),
            'type' => AuditRules::typeLabel($log->auditable_type, $products),
            'record' => $log->auditable_label,
            'tenant' => $viewer ? null : $log->tenant?->name,
            'ip' => $viewer ? null : $log->ip,
            'changes' => collect($log->changes ?? [])->map(fn (array $change) => [
                'field' => AuditRules::fieldLabel($change['field']),
                'old' => $change['old'] ?? null,
                'new' => $change['new'] ?? null,
                'masked' => (bool) ($change['masked'] ?? false),
            ])->values()->all(),
        ];
    }

    protected function actorLabel(AuditLog $log, ?Tenant $viewer): string
    {
        return match ($log->actor_type) {
            AuditActor::Suporte => 'Suporte do Marcaí'.($viewer || ! $log->actor_name ? '' : ' ('.$log->actor_name.')'),
            AuditActor::Site => $log->tenant ? 'Cliente pelo site' : 'Visitante do site',
            AuditActor::Automatico => 'Automático',
            AuditActor::Pessoa => $viewer && $log->actor && $log->actor->tenant_id !== $viewer->id
                ? 'Equipe do Marcaí'
                : ($log->actor_name ?? 'Pessoa removida'),
        };
    }

    protected function sourceLabel(AuditLog $log): ?string
    {
        if ($log->actor_type === AuditActor::Automatico) {
            return $log->source ? (self::COMMANDS[$log->source] ?? $log->source) : null;
        }

        return match (true) {
            str_starts_with((string) $log->source, 'panel.') => 'pelo painel',
            str_starts_with((string) $log->source, 'admin.') => 'pela administração',
            default => 'pelo site',
        };
    }

    protected function since(string $period): CarbonInterface
    {
        return match ($period) {
            'hoje' => now()->startOfDay(),
            '30' => now()->subDays(30),
            '90' => now()->subDays(90),
            'tudo' => now()->subMonths(self::RETENTION_MONTHS),
            default => now()->subDays(7),
        };
    }

    public function options(?Tenant $tenant = null): array
    {
        $products = (bool) $tenant?->sellsProducts();
        $types = $tenant ? AuditRules::OWNER_TYPES : array_keys(AuditRules::TYPES);

        return [
            'types' => collect($types)->map(fn (string $type) => ['value' => $type, 'label' => AuditRules::typeLabel($type, $products)])->sortBy('label')->values()->all(),
            'events' => collect(AuditEvent::cases())->map(fn (AuditEvent $event) => ['value' => $event->value, 'label' => Str::ucfirst($event->label())])->values()->all(),
            'statuses' => collect(self::STATUSES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'scopes' => collect(self::SCOPES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'origins' => collect(AuditActor::cases())->map(fn (AuditActor $actor) => ['value' => $actor->value, 'label' => $actor->label()])->values()->all(),
            'periods' => collect(self::PERIODS)->map(fn (string $label, string|int $value) => ['value' => (string) $value, 'label' => $label])->values()->all(),
            'retention_months' => self::RETENTION_MONTHS,
        ];
    }

    public function prune(): int
    {
        return AuditLog::query()->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS))->delete();
    }
}
