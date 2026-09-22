<?php

namespace App\Enums;

enum PaymentMethod: int
{
    case Pix = 1;
    case Dinheiro = 2;
    case Cartao = 3;
    case Transferencia = 4;
    case Outro = 5;

    public function label(): string
    {
        return match ($this) {
            self::Pix => 'Pix',
            self::Dinheiro => 'Dinheiro',
            self::Cartao => 'Cartão',
            self::Transferencia => 'Transferência',
            self::Outro => 'Outro',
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
            ],
            self::cases()
        );
    }
}
