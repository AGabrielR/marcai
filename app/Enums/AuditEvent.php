<?php

namespace App\Enums;

enum AuditEvent: int
{
    case Criou = 1;
    case Alterou = 2;
    case Removeu = 3;
    case Restaurou = 4;
    case ApagouDeVez = 5;

    public function label(): string
    {
        return match ($this) {
            self::Criou => 'criou',
            self::Alterou => 'alterou',
            self::Removeu => 'removeu',
            self::Restaurou => 'restaurou',
            self::ApagouDeVez => 'apagou de vez',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Criou => 'green',
            self::Alterou => 'blue',
            self::Removeu, self::ApagouDeVez => 'red',
            self::Restaurou => 'teal',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
