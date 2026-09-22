<?php

namespace App\Enums;

enum AppointmentStatus: int
{
    case Pendente = 1;
    case Confirmado = 2;
    case Concluido = 3;
    case Cancelado = 4;

    public function label(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Confirmado => 'Confirmado',
            self::Concluido => 'Concluído',
            self::Cancelado => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pendente => 'amber',
            self::Confirmado => 'blue',
            self::Concluido => 'green',
            self::Cancelado => 'zinc',
        };
    }

    public function blocksSlot(): bool
    {
        return $this !== self::Cancelado;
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
                'color' => $case->color(),
            ],
            self::cases()
        );
    }
}
