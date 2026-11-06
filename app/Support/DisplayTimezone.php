<?php

namespace App\Support;

class DisplayTimezone
{
    public const COOKIE = 'marcai_tz';

    public const PLACES = [
        'America/Sao_Paulo' => 'Brasília',
        'America/Bahia' => 'Salvador',
        'America/Fortaleza' => 'Fortaleza',
        'America/Recife' => 'Recife',
        'America/Belem' => 'Belém',
        'America/Manaus' => 'Manaus',
        'America/Cuiaba' => 'Cuiabá',
        'America/Rio_Branco' => 'Rio Branco',
    ];

    public static function label(string $timezone): string
    {
        return 'horário de '.(self::PLACES[$timezone] ?? str_replace('_', ' ', substr(strrchr($timezone, '/') ?: $timezone, 1) ?: $timezone));
    }

    public static function current(): string
    {
        $fromBrowser = request()?->cookie(self::COOKIE);

        if (is_string($fromBrowser) && in_array($fromBrowser, timezone_identifiers_list(), true)) {
            return $fromBrowser;
        }

        return app(TenantContext::class)->current()?->timezone ?? config('app.timezone');
    }
}
