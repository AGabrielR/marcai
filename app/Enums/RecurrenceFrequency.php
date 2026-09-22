<?php

namespace App\Enums;

enum RecurrenceFrequency: int
{
    case Semanal = 1;
    case Quinzenal = 2;
    case Mensal = 3;
    case Diaria = 4;

    public function label(): string
    {
        return match ($this) {
            self::Semanal => 'Semanal',
            self::Quinzenal => 'Quinzenal',
            self::Mensal => 'Mensal',
            self::Diaria => 'Diária',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Semanal => 'Toda semana, no mesmo dia',
            self::Quinzenal => 'A cada duas semanas',
            self::Mensal => 'Todo mês, na mesma data',
            self::Diaria => 'Todo dia',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => [
                'value' => $case->value,
                'label' => $case->label(),
                'description' => $case->description(),
            ],
            self::cases()
        );
    }
}
