<?php

namespace App\Enums;

enum PaymentGateway: int
{
    case MercadoPago = 1;

    public function label(): string
    {
        return match ($this) {
            self::MercadoPago => 'Mercado Pago',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
