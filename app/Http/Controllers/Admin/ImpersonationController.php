<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccessEvent;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AccessLogService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class ImpersonationController extends Controller
{
    protected const VALIDADE_SEGUNDOS = 60;

    public function __construct(
        protected TenantContext $context,
        protected AccessLogService $access,
    ) {}

    public function start(Tenant $tenant): JsonResponse
    {
        $admin = Auth::user();

        abort_unless($admin?->role === UserRole::Admin, 403);

        $owner = $this->owner($tenant);

        if (! $owner) {
            return response()->json([
                'error' => 'Este cliente ainda não tem um acesso criado. Cadastre o dono antes de entrar no painel.',
            ], 422);
        }

        $link = URL::temporarySignedRoute(
            'panel.impersonate',
            now()->addSeconds(self::VALIDADE_SEGUNDOS),
            ['tenant' => $tenant->id, 'admin' => $admin->id],
            absolute: false,
        );

        Log::info('admin pediu acesso ao painel do cliente', [
            'admin_id' => $admin->id,
            'tenant_id' => $tenant->id,
        ]);

        return response()->json(['url' => rtrim($tenant->url, '/').$link]);
    }

    public function enter(Request $request): RedirectResponse
    {
        abort_unless($request->hasValidSignature(absolute: false), 403);

        $tenant = $this->context->currentOrFail();

        abort_unless((int) $request->query('tenant') === $tenant->id, 403);

        $admin = User::where('id', $request->query('admin'))
            ->whereIn('role', [UserRole::Admin->value, UserRole::Vendedor->value])
            ->where('active', true)
            ->first();

        abort_unless($admin !== null && app(\App\Services\ProspectService::class)->canEnterDemo($admin, $tenant), 403);

        $owner = $this->owner($tenant);

        abort_unless($owner !== null, 403);

        Auth::login($owner);
        $request->session()->regenerate();
        $request->session()->put('impersonator', [
            'id' => $admin->id,
            'name' => $admin->name,
        ]);

        $this->access->record(AccessEvent::SuporteEntrou, $request, user: $owner, tenant: $tenant, actor: $admin);

        Log::info('admin entrou no painel do cliente', [
            'admin_id' => $admin->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
        ]);

        return redirect()->route('panel.dashboard');
    }

    public function leave(Request $request): JsonResponse
    {
        $impersonator = $request->session()->get('impersonator');

        if ($impersonator) {
            $this->access->record(
                AccessEvent::SuporteSaiu,
                $request,
                user: $request->user(),
                tenant: $this->context->current(),
                actor: User::withTrashed()->find($impersonator['id']),
            );
        }

        $tenant = $this->context->current();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($impersonator) {
            Log::info('admin saiu do painel do cliente', ['admin_id' => $impersonator['id']]);
        }

        return response()->json(['url' => rtrim(config('app.url'), '/').($tenant?->isProspectDemo() ? '/admin/prospeccao' : '/admin/tenants')]);
    }

    protected function owner(Tenant $tenant): ?User
    {
        return $tenant->users()
            ->where('role', UserRole::Cliente->value)
            ->where('active', true)
            ->orderBy('id')
            ->first();
    }
}
