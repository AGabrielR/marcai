<?php

namespace App\Enums;

enum CostRecurrence: int
{
    case Mensal = 1;
    case Anual = 2;
    case Unica = 3;

    public function label(): string
    {
        return match ($this) {
            self::Mensal => 'Mensal',
            self::Anual => 'Anual',
            self::Unica => 'Única',
        };
    }

    public function monthlyFactor(): float
    {
        return match ($this) {
            self::Mensal => 1.0,
            self::Anual => 1 / 12,
            self::Unica => 0.0,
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
