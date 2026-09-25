<?php

namespace App\Http\Middleware;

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
