<?php

namespace App\Enums;

enum ErrorSource: int
{
    case Servidor = 1;
    case Navegador = 2;

    public function label(): string
    {
        return match ($this) {
            self::Servidor => 'Servidor',
            self::Navegador => 'Navegador',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
