<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Enums\AccessEvent;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\AccessLogService;
use App\Services\FunnelService;
use App\Support\LoginThrottle;
use App\Support\Phone;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected LoginThrottle $throttle,
        protected AccessLogService $access,
        protected FunnelService $funnel,
    ) {}

    public function create(Request $request): Response
    {
        if (! $this->context->has()) {
            $this->funnel->discountLoginVisit($request->session()->getId());
        }

        return Inertia::render('Auth/Login', [
            'isCentral' => ! $this->context->has(),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $login = trim($request->string('login')->toString());
        $tenant = $this->context->current();

        $field = Phone::looksLikePhone($login) ? 'phone' : 'email';
        $value = $field === 'phone' ? Phone::normalize($login) : $login;

        $credentials = [$field => $value, 'password' => $request->string('password')->toString()];

        $this->throttle->ensureAllowed((string) $value, (string) $request->ip());

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            $locked = $this->throttle->failed((string) $value, (string) $request->ip());
            $known = $value ? User::query()->where($field, $value)->first() : null;

            $this->access->record(
                $locked ? AccessEvent::Bloqueio : AccessEvent::SenhaErrada,
                $request,
                user: $known,
                tenant: $tenant,
                login: (string) $value,
            );

            $this->throttle->ensureAllowed((string) $value, (string) $request->ip());

            throw ValidationException::withMessages([
                'login' => 'Estas credenciais não conferem com nossos registros.',
            ]);
        }

        $this->throttle->succeeded((string) $value, (string) $request->ip());

        $user = Auth::user();

        if (! $user->active) {
            Auth::logout();
            $this->access->record(AccessEvent::Recusado, $request, user: $user, tenant: $tenant);

            throw ValidationException::withMessages([
                'login' => 'Este acesso está inativo.',
            ]);
        }

        if ($tenant && $user->tenant_id !== $tenant->id) {
            Auth::logout();
            $this->access->record(AccessEvent::Recusado, $request, user: $user, tenant: $tenant);

            throw ValidationException::withMessages([
                'login' => 'Este acesso não pertence a esta agenda.',
            ]);
        }

        if ($tenant && ($pause = app(\App\Services\ScheduleBlockService::class)->accessPause($user))) {
            Auth::logout();
            $this->access->record(AccessEvent::Recusado, $request, user: $user, tenant: $tenant);

            throw ValidationException::withMessages([
                'login' => \App\Services\ScheduleBlockService::pauseMessage($pause),
            ]);
        }

        if (! $tenant && ! $user->isAdmin() && ! $user->sellsForPartner()) {
            Auth::logout();
            $this->access->record(AccessEvent::Recusado, $request, user: $user, tenant: $tenant);

            throw ValidationException::withMessages([
                'login' => 'Use o endereço da sua agenda para acessar o painel.',
            ]);
        }

        $request->session()->regenerate();
        $this->access->record(AccessEvent::Entrada, $request, user: $user, tenant: $tenant);

        if ($tenant) {
            return redirect()->intended(route('panel.dashboard'));
        }

        return redirect()->intended($user->isSeller() ? route('admin.sales') : route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $impersonator = $request->session()->get('impersonator');

        if ($impersonator) {
            $this->access->record(AccessEvent::SuporteSaiu, $request, user: $user, tenant: $this->context->current(), actor: User::withTrashed()->find($impersonator['id']));
        } elseif ($user) {
            $this->access->record(AccessEvent::Saida, $request, user: $user, tenant: $this->context->current());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
