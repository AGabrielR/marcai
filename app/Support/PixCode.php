<?php

namespace App\Support;

class PixCode
{
    public static function fields(string $code): array
    {
        $fields = [];
        $position = 0;

        while ($position + 4 <= strlen($code)) {
            $id = substr($code, $position, 2);
            $length = substr($code, $position + 2, 2);

            if (! ctype_digit($id) || ! ctype_digit($length)) {
                break;
            }

            $fields[$id] = substr($code, $position + 4, (int) $length);
            $position += 4 + (int) $length;
        }

        return $fields;
    }

    public static function crc(string $payload): string
    {
        $crc = 0xFFFF;

        for ($i = 0; $i < strlen($payload); $i++) {
            $crc ^= ord($payload[$i]) << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }

    public static function valid(string $code): bool
    {
        $code = trim($code);

        return str_starts_with($code, '000201')
            && strlen($code) > 8
            && substr($code, -8, 4) === '6304'
            && strtoupper(substr($code, -4)) === self::crc(substr($code, 0, -4));
    }

    public static function amount(?string $code): ?float
    {
        if (! $code) {
            return null;
        }

        $value = self::fields(trim($code))['54'] ?? null;

        return $value !== null && is_numeric($value) ? round((float) $value, 2) : null;
    }
}
