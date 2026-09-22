<?php

namespace App\Enums;

enum Weekday: int
{
    case Domingo = 0;
    case Segunda = 1;
    case Terca = 2;
    case Quarta = 3;
    case Quinta = 4;
    case Sexta = 5;
    case Sabado = 6;

    public function label(): string
    {
        return match ($this) {
            self::Domingo => 'Domingo',
            self::Segunda => 'Segunda-feira',
            self::Terca => 'Terça-feira',
            self::Quarta => 'Quarta-feira',
            self::Quinta => 'Quinta-feira',
            self::Sexta => 'Sexta-feira',
            self::Sabado => 'Sábado',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Domingo => 'Dom',
            self::Segunda => 'Seg',
            self::Terca => 'Ter',
            self::Quarta => 'Qua',
            self::Quinta => 'Qui',
            self::Sexta => 'Sex',
            self::Sabado => 'Sáb',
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
                'short_label' => $case->shortLabel(),
            ],
            self::cases()
        );
    }
}
