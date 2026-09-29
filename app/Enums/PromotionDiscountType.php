<?php

namespace App\Enums;

enum PromotionDiscountType: int
{
    case Percentual = 1;
    case Valor = 2;

    public function label(): string
    {
        return match ($this) {
            self::Percentual => 'Percentual',
            self::Valor => 'Valor fixo',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
