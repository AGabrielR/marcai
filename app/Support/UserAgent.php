<?php

namespace App\Support;

class UserAgent
{
    public static function describe(?string $agent): string
    {
        if (! $agent) {
            return 'Aparelho desconhecido';
        }

        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X'), str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'CrOS') => 'Chromebook',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        $browser = match (true) {
            str_contains($agent, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agent, 'Edg/'), str_contains($agent, 'EdgA/'), str_contains($agent, 'EdgiOS/') => 'Edge',
            str_contains($agent, 'OPR/'), str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/'), str_contains($agent, 'FxiOS/') => 'Firefox',
            str_contains($agent, 'CriOS/'), str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };

        if (! $system && ! $browser) {
            return 'Aparelho desconhecido';
        }

        if (! $system) {
            return $browser;
        }

        return $browser ? "{$browser} no {$system}" : $system;
    }
}
