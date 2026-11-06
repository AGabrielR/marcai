<?php

namespace App\Enums;

enum BookingWindow: int
{
    case Movel = 1;
    case Mensal = 2;

    public function label(): string
    {
        return match ($this) {
            self::Movel => 'Sempre os próximos dias',
            self::Mensal => 'Um mês de cada vez',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Movel => 'A agenda anda sozinha: todo dia abre mais um dia lá na frente.',
            self::Mensal => 'O mês seguinte abre num dia e hora fixos, como quem monta a escala do mês.',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(fn (self $window) => [
            'value' => $window->value,
            'label' => $window->label(),
            'description' => $window->description(),
        ], self::cases());
    }
}
