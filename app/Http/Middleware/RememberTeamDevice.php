<?php

namespace App\Http\Middleware;

use App\Support\TeamDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RememberTeamDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->user() && ! TeamDevice::is($request)) {
            $response->headers->setCookie(TeamDevice::cookie());
        }

        return $response;
    }
}
