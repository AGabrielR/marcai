<?php

namespace App\Enums;

enum ClubMembershipStatus: int
{
    case Ativa = 1;
    case Pausada = 2;
    case Cancelada = 3;

    public function label(): string
    {
        return match ($this) {
            self::Ativa => 'Ativa',
            self::Pausada => 'Pausada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Ativa => 'green',
            self::Pausada => 'amber',
            self::Cancelada => 'zinc',
        };
    }

    public function covers(): bool
    {
        return $this === self::Ativa;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
