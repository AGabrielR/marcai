<?php

namespace App\Enums;

enum ChangeRequestStatus: int
{
    case Pendente = 1;
    case Aprovada = 2;
    case Recusada = 3;

    public function label(): string
    {
        return match ($this) {
            self::Pendente => 'Aguardando aprovação',
            self::Aprovada => 'Aprovada',
            self::Recusada => 'Recusada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pendente => 'amber',
            self::Aprovada => 'green',
            self::Recusada => 'red',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases()
        );
    }
}
