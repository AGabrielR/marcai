<?php

namespace App\Enums;

enum AuditActor: int
{
    case Pessoa = 1;
    case Suporte = 2;
    case Site = 3;
    case Automatico = 4;

    public function label(): string
    {
        return match ($this) {
            self::Pessoa => 'Pessoa da equipe',
            self::Suporte => 'Suporte do Marcaí',
            self::Site => 'Pelo site',
            self::Automatico => 'Automático',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
