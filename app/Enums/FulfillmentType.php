<?php

namespace App\Enums;

enum FulfillmentType: int
{
    case Retirada = 1;
    case Entrega = 2;

    public function label(): string
    {
        return match ($this) {
            self::Retirada => 'Retirada',
            self::Entrega => 'Entrega',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Retirada => 'O cliente busca no local combinado',
            self::Entrega => 'Você leva no endereço do cliente',
        };
    }

    public function requiresAddress(): bool
    {
        return $this === self::Entrega;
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
