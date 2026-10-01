<?php

namespace App\Support;

use Carbon\CarbonInterface;

class BrazilianDate
{
    public const DATE = 'd/m/Y';

    public const DATE_TIME = 'd/m/Y H:i:s';

    public static function date(?CarbonInterface $value): ?string
    {
        return $value?->format(self::DATE);
    }

    public static function dateTime(?CarbonInterface $value): ?string
    {
        return $value?->copy()->setTimezone(DisplayTimezone::current())->format(self::DATE_TIME);
    }
}
