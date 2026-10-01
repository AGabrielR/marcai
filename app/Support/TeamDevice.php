<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

class TeamDevice
{
    public const COOKIE = 'marcai_equipe';

    public static function cookie(): Cookie
    {
        $central = (string) config('app.central_domain');

        return cookie(
            self::COOKIE,
            '1',
            60 * 24 * 400,
            '/',
            str_contains($central, '.') ? '.'.$central : null,
            null,
            true,
        );
    }

    public static function is(Request $request): bool
    {
        return $request->cookie(self::COOKIE) === '1';
    }
}
