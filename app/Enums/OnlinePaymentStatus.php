<?php

namespace App\Enums;

enum OnlinePaymentStatus: int
{
    case Pendente = 1;
    case Pago = 2;
    case Expirado = 3;
    case Cancelado = 4;

    public function label(): string
    {
        return match ($this) {
            self::Pendente => 'Aguardando o Pix',
            self::Pago => 'Pago',
            self::Expirado => 'Venceu',
            self::Cancelado => 'Cancelado',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
