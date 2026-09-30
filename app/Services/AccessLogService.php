<?php

namespace App\Services;

use App\Enums\AccessEvent;
use App\Enums\UserRole;
use App\Models\AccessLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\BrazilianDate;
use App\Support\LoginThrottle;
use App\Support\UserAgent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class AccessLogService
{
    public const RETENTION_MONTHS = 6;

    public const PERIODS = [
        'hoje' => 'Hoje',
        '7' => 'Últimos 7 dias',
        '30' => 'Últimos 30 dias',
        'tudo' => 'Últimos 6 meses',
    ];

    public function record(
        AccessEvent $event,
        Request $request,
        ?User $user = null,
        ?Tenant $tenant = null,
        ?string $login = null,
        ?User $actor = null,
    ): ?AccessLog {
        try {
            $agent = (string) $request->userAgent();

            return AccessLog::create([
                'event' => $event,
                'user_id' => $user?->id,
                'tenant_id' => $tenant?->id ?? $user?->tenant_id,
                'actor_id' => $actor?->id,
                'login' => $login !== null && $login !== '' ? mb_substr(LoginThrottle::mask($login), 0, 120) : null,
                'ip' => $request->ip(),
                'device' => mb_substr(UserAgent::describe($agent), 0, 80),
                'user_agent' => $agent !== '' ? mb_substr($agent, 0, 255) : null,
            ]);
        } catch (Throwable $exception) {
            Log::warning('não foi possível gravar o registro de acesso', ['event' => $event->name, 'error' => $exception->getMessage()]);

            return null;
        }
    }

    public function search(array $filters): LengthAwarePaginator
    {
        $period = $filters['periodo'] ?? '7';
        $search = trim((string) ($filters['busca'] ?? ''));

        return AccessLog::query()
            ->with(['user:id,name,email,phone,role,tenant_id,deleted_at', 'tenant:id,name,slug,deleted_at', 'actor:id,name,deleted_at'])
            ->when(isset($filters['tipo']) && AccessEvent::tryFrom((int) $filters['tipo']), fn ($query) => $query->where('event', (int) $filters['tipo']))
            ->when(! empty($filters['negocio']), fn ($query) => $filters['negocio'] === 'plataforma'
                ? $query->whereNull('tenant_id')
                : $query->where('tenant_id', (int) $filters['negocio']))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereHas('user', fn ($users) => $users->withTrashed()->where(fn ($match) => $match
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
                ->orWhere('ip', $search)))
            ->where('created_at', '>=', $this->since($period))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AccessLog $log) => $this->format($log));
    }

    protected function since(string $period)
    {
        return match ($period) {
            'hoje' => now()->startOfDay(),
            '30' => now()->subDays(30),
            'tudo' => now()->subMonths(self::RETENTION_MONTHS),
            default => now()->subDays(7),
        };
    }

    public function format(AccessLog $log): array
    {
        return [
            'id' => $log->id,
            'at' => BrazilianDate::dateTime($log->created_at),
            'event' => [
                'value' => $log->event->value,
                'label' => $log->event->label(),
                'color' => $log->event->color(),
            ],
            'user' => $log->user ? [
                'id' => $log->user->id,
                'name' => $log->user->name,
                'role' => self::roleLabel($log->user),
            ] : null,
            'tenant' => $log->tenant?->name,
            'actor' => $log->actor?->name,
            'login' => $log->login,
            'ip' => $log->ip,
            'device' => $log->device,
        ];
    }

    public static function roleLabel(User $user): string
    {
        return $user->role === UserRole::Cliente ? 'Dono' : $user->role->label();
    }

    public function prune(): int
    {
        return AccessLog::query()
            ->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS))
            ->delete();
    }
}
