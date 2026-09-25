<?php

namespace App\Support;

class Phone
{
    public static function digits(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    public static function looksLikePhone(?string $value): bool
    {
        $value = trim((string) $value);

        if ($value === '' || str_contains($value, '@')) {
            return false;
        }

        return strlen((string) self::digits($value)) >= 10;
    }

    public static function format(?string $value): ?string
    {
        $digits = self::digits($value);

        if ($digits === null || strlen($digits) < 10) {
            return $value ?: null;
        }

        $area = substr($digits, 0, 2);
        $rest = substr($digits, 2);
        $split = strlen($rest) > 8 ? 5 : 4;

        return sprintf('(%s) %s-%s', $area, substr($rest, 0, $split), substr($rest, $split));
    }
}
