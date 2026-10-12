<?php

namespace App\Http\Middleware;

use App\Services\ScheduleBlockService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantUser
{
    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        $tenant = $this->context->currentOrFail();

        if ($user && $user->active && $user->tenant_id === $tenant->id) {
            $pause = app(ScheduleBlockService::class)->accessPause($user);

            if ($pause && ! $request->session()->has('impersonator')) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors(['login' => ScheduleBlockService::pauseMessage($pause)]);
            }

            return $next($request);
        }

        if ($user && $user->tenant_id === null) {
            return Inertia::render('Errors/WrongPanel', [
                'tenant' => ['name' => $tenant->name, 'slug' => $tenant->slug],
                'user' => ['name' => $user->name, 'role' => $user->role->label()],
                'centralUrl' => config('app.url'),
            ])->toResponse($request)->setStatusCode(403);
        }

        abort(403);
    }
}
