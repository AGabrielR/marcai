<?php

namespace App\Services;

use App\Events\PresenceChanged;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PresenceService
{
    public const KEY = 'presence:tabs';

    public const TTL_SECONDS = 150;

    public const SEEN_EVERY_MINUTES = 5;

    public const SCREENS = [
        '/admin/dashboard' => 'Visão geral',
        '/admin/tenants' => 'Clientes',
        '/admin/financeiro' => 'Financeiro',
        '/admin/relatorios' => 'Relatórios',
        '/admin/comunicados' => 'Comunicados',
        '/admin/saude' => 'Saúde do sistema',
        '/admin/acessos' => 'Acessos',
        '/admin/minhas-vendas' => 'Minhas vendas',
        '/admin/minha-conta' => 'Minha conta',
        '/painel/dashboard' => 'Agenda do dia',
        '/painel/agendamentos' => 'Agendamentos',
        '/painel/pedidos' => 'Novo pedido',
        '/painel/clientes' => 'Clientes',
        '/painel/clube' => 'Assinaturas',
        '/painel/promocoes' => 'Promoções',
        '/painel/servicos' => 'Serviços',
        '/painel/profissionais' => 'Profissionais',
        '/painel/comunicados' => 'Comunicados',
        '/painel/avisos' => 'Comunicados',
        '/painel/equipe' => 'Equipe',
        '/painel/locais' => 'Locais',
        '/painel/cobrancas' => 'A receber',
        '/painel/bloqueios' => 'Férias e bloqueios',
        '/painel/relatorios' => 'Relatórios',
        '/painel/avaliacoes' => 'Avaliações',
        '/painel/configuracoes' => 'Configurações',
        '/painel/divulgar' => 'Divulgar',
        '/painel/minha-conta' => 'Minha conta',
        '/login' => 'Tela de entrada',
        '/termos' => 'Termos de uso',
        '/privacidade' => 'Privacidade',
    ];

    public function __construct(protected TenantContext $context) {}

    public function touch(string $tab, Request $request, string $path, bool $visible = true): void
    {
        $user = $request->user();
        $tenant = $this->context->current();
        $impersonator = $request->session()->get('impersonator');

        $entry = [
            'session' => sha1((string) $request->session()->getId()),
            'user_id' => $user?->id,
            'name' => $user?->name,
            'role' => $user ? AccessLogService::roleLabel($user) : null,
            'tenant_id' => $tenant?->id ?? $user?->tenant_id,
            'tenant' => $tenant?->name,
            'area' => $this->area($tenant !== null, $path),
            'screen' => $this->screen($tenant, $path),
            'device' => UserAgent::describe($request->userAgent()),
            'visible' => $visible,
            'impersonator' => $impersonator['name'] ?? null,
        ];

        $changed = $this->mutate(function (array $tabs) use ($tab, $entry) {
            $previous = $tabs[$tab] ?? null;
            $now = now()->timestamp;
            $tabs[$tab] = $entry + ['since' => $previous['since'] ?? $now, 'seen' => $now];

            return [$tabs, ! $previous || $this->differs($previous, $entry)];
        });

        if ($user && ! $impersonator) {
            $this->markSeen($user);
        }

        if ($changed) {
            $this->announce();
        }
    }

    public function leave(string $tab, Request $request): void
    {
        $session = sha1((string) $request->session()->getId());

        $changed = $this->mutate(function (array $tabs) use ($tab, $session) {
            if (! isset($tabs[$tab]) || $tabs[$tab]['session'] !== $session) {
                return [$tabs, false];
            }

            unset($tabs[$tab]);

            return [$tabs, true];
        });

        if ($changed) {
            $this->announce();
        }
    }

    public function sweep(): bool
    {
        $changed = $this->mutate(fn (array $tabs) => [$tabs, false]);

        if ($changed) {
            $this->announce();
        }

        return $changed;
    }

    public function snapshot(): array
    {
        $tabs = $this->fresh(Cache::get(self::KEY, []));

        $users = collect($tabs)
            ->filter(fn (array $entry) => $entry['user_id'] !== null)
            ->groupBy('user_id')
            ->map(function ($entries) {
                $latest = $entries->sortByDesc('seen')->first();

                return [
                    'user_id' => $latest['user_id'],
                    'name' => $latest['name'],
                    'role' => $latest['role'],
                    'tenant' => $latest['tenant'],
                    'area' => $latest['area'],
                    'screen' => $latest['screen'],
                    'device' => $latest['device'],
                    'visible' => $entries->contains('visible', true),
                    'impersonator' => $latest['impersonator'],
                    'tabs' => $entries->count(),
                    'since' => $entries->min('since'),
                ];
            })
            ->sortBy([['tenant', 'asc'], ['name', 'asc']])
            ->values();

        $visitors = collect($tabs)
            ->filter(fn (array $entry) => $entry['user_id'] === null)
            ->groupBy(fn (array $entry) => $entry['tenant'] ?? 'Site do Marcaí')
            ->map(fn ($entries, string $place) => ['place' => $place, 'count' => $entries->unique('session')->count()])
            ->sortByDesc('count')
            ->values();

        return [
            'users' => $users->all(),
            'visitors' => $visitors->all(),
            'totals' => [
                'users' => $users->count(),
                'visitors' => $visitors->sum('count'),
            ],
        ];
    }

    public function totals(): array
    {
        return $this->snapshot()['totals'];
    }

    protected function mutate(callable $change): bool
    {
        try {
            return Cache::lock(self::KEY.':lock', 5)->block(3, function () use ($change) {
                $stored = Cache::get(self::KEY, []);
                $tabs = $this->fresh($stored);
                $expired = count($tabs) !== count($stored);

                [$tabs, $changed] = $change($tabs);

                Cache::put(self::KEY, $tabs, now()->addDay());

                return $changed || $expired;
            });
        } catch (Throwable $exception) {
            Log::warning('presença não atualizada', ['error' => $exception->getMessage()]);

            return false;
        }
    }

    protected function fresh(array $tabs): array
    {
        $limit = now()->timestamp - self::TTL_SECONDS;

        return array_filter($tabs, fn (array $entry) => ($entry['seen'] ?? 0) >= $limit);
    }

    protected function differs(array $previous, array $entry): bool
    {
        foreach (['user_id', 'tenant_id', 'area', 'screen', 'visible', 'impersonator'] as $field) {
            if (($previous[$field] ?? null) !== $entry[$field]) {
                return true;
            }
        }

        return false;
    }

    protected function markSeen(User $user): void
    {
        if ($user->last_seen_at && $user->last_seen_at->gt(now()->subMinutes(self::SEEN_EVERY_MINUTES))) {
            return;
        }

        $user->forceFill(['last_seen_at' => now()])->saveQuietly();
    }

    protected function announce(): void
    {
        try {
            PresenceChanged::dispatch($this->totals());
        } catch (Throwable $exception) {
            Log::warning('aviso de presença não enviado', ['error' => $exception->getMessage()]);
        }
    }

    protected function area(bool $onTenant, string $path): string
    {
        if ($onTenant) {
            return str_starts_with($path, '/painel') ? 'Painel' : 'Página pública';
        }

        return str_starts_with($path, '/admin') ? 'Administração' : 'Site do Marcaí';
    }

    protected function screen(?Tenant $tenant, string $path): string
    {
        $onTenant = $tenant !== null;
        $best = null;

        foreach (self::SCREENS as $prefix => $label) {
            if (($path === $prefix || str_starts_with($path, $prefix.'/')) && ($best === null || strlen($prefix) > strlen($best))) {
                $best = $prefix;
            }
        }

        if ($best !== null) {
            return self::SCREENS[$best];
        }

        if ($path === '/') {
            return $onTenant ? ($tenant->sellsProducts() ? 'Pedido' : 'Agendamento') : 'Página inicial';
        }

        if (str_starts_with($path, '/agendamento/')) {
            return 'Confirmação';
        }

        if (str_starts_with($path, '/avaliacao/')) {
            return 'Avaliação';
        }

        return $onTenant ? 'Página pública' : 'Site do Marcaí';
    }
}
