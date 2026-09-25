<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

class PurgeLegacySessionCookie
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $domain = config('session.legacy_domain');

        if (! $domain) {
            return $response;
        }

        foreach ([config('session.cookie'), 'XSRF-TOKEN'] as $name) {
            $response->headers->setCookie(Cookie::create(
                name: $name,
                value: '',
                expire: 1,
                path: config('session.path') ?: '/',
                domain: $domain,
                secure: config('session.secure'),
                httpOnly: $name !== 'XSRF-TOKEN',
                raw: false,
                sameSite: config('session.same_site') ?: null,
            ));
        }

        return $response;
    }
}
