<?php

namespace App\Support;

class Phone
{
    public const AREA_CODES = [
        11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38,
        41, 42, 43, 44, 45, 46, 47, 48, 49, 51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69,
        71, 73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89, 91, 92, 93, 94, 95, 96, 97, 98, 99,
    ];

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

        if (str_starts_with($digits, '0')) {
            $trimmed = ltrim($digits, '0');

            if (strlen($trimmed) >= 12) {
                $trimmed = substr($trimmed, 2);
            }

            if (strlen($trimmed) >= 10 && in_array((int) substr($trimmed, 0, 2), self::AREA_CODES, true)) {
                $digits = $trimmed;
            }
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
