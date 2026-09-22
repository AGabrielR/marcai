<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantUser
{
    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        $tenant = $this->context->currentOrFail();

        abort_unless($user && $user->active && $user->tenant_id === $tenant->id, 403);

        return $next($request);
    }
}
