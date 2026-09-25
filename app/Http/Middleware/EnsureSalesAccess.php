<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSalesAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        abort_unless($user && $user->active && ($user->isAdmin() || $user->sellsForPartner()), 403);

        return $next($request);
    }
}
