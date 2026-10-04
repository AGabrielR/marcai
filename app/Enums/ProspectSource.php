<?php

namespace App\Enums;

enum ProspectSource: int
{
    case Lista = 1;
    case Site = 2;

    public function label(): string
    {
        return match ($this) {
            self::Lista => 'Lista',
            self::Site => 'Pediu pelo site',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
