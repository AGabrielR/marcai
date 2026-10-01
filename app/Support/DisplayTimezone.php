<?php

namespace App\Support;

class DisplayTimezone
{
    public const COOKIE = 'marcai_tz';

    public static function current(): string
    {
        $fromBrowser = request()?->cookie(self::COOKIE);

        if (is_string($fromBrowser) && in_array($fromBrowser, timezone_identifiers_list(), true)) {
            return $fromBrowser;
        }

        return app(TenantContext::class)->current()?->timezone ?? config('app.timezone');
    }
}
