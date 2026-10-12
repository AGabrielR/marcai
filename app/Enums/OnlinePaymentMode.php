<?php

namespace App\Enums;

enum OnlinePaymentMode: int
{
    case Desligado = 1;
    case Oferecer = 2;
    case Exigir = 3;

    public function label(): string
    {
        return match ($this) {
            self::Desligado => 'Não pedir',
            self::Oferecer => 'Oferecer',
            self::Exigir => 'Exigir',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
