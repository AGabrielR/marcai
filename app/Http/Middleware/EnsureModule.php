<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModule
{
    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->context->currentOrFail()->usesModule($module), 404);

        return $next($request);
    }
}
