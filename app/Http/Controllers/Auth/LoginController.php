<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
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
    ) {}

    public function create(): Response
    {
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
            $this->throttle->failed((string) $value, (string) $request->ip());
            $this->throttle->ensureAllowed((string) $value, (string) $request->ip());

            throw ValidationException::withMessages([
                'login' => 'Estas credenciais não conferem com nossos registros.',
            ]);
        }

        $this->throttle->succeeded((string) $value, (string) $request->ip());

        $user = Auth::user();

        if (! $user->active) {
            Auth::logout();

            throw ValidationException::withMessages([
                'login' => 'Este acesso está inativo.',
            ]);
        }

        if ($tenant && $user->tenant_id !== $tenant->id) {
            Auth::logout();

            throw ValidationException::withMessages([
                'login' => 'Este acesso não pertence a esta agenda.',
            ]);
        }

        if (! $tenant && ! $user->isAdmin() && ! $user->sellsForPartner()) {
            Auth::logout();

            throw ValidationException::withMessages([
                'login' => 'Use o endereço da sua agenda para acessar o painel.',
            ]);
        }

        $request->session()->regenerate();

        if ($tenant) {
            return redirect()->intended(route('panel.dashboard'));
        }

        return redirect()->intended($user->isSeller() ? route('admin.sales') : route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
