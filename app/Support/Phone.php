<?php

namespace App\Support;

class Phone
{
    public static function digits(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    public static function normalize(?string $value): ?string
    {
        $digits = self::digits($value);

        if ($digits === null) {
            return null;
        }

        if (strlen($digits) >= 12 && str_starts_with($digits, '55')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 10 && in_array($digits[2], ['6', '7', '8', '9'], true)) {
            $digits = substr($digits, 0, 2).'9'.substr($digits, 2);
        }

        return $digits;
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
        $digits = self::normalize($value);

        if ($digits === null || strlen($digits) < 10) {
            return $value ?: null;
        }

        $area = substr($digits, 0, 2);
        $rest = substr($digits, 2);
        $split = strlen($rest) > 8 ? 5 : 4;

        return sprintf('(%s) %s-%s', $area, substr($rest, 0, $split), substr($rest, $split));
    }
}
