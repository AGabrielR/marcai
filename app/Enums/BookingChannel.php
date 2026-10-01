<?php

namespace App\Enums;

enum BookingChannel: int
{
    case Site = 1;
    case Painel = 2;

    public function label(): string
    {
        return match ($this) {
            self::Site => 'Pelo link',
            self::Painel => 'Pelo painel',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
