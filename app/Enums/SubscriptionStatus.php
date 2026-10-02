<?php

namespace App\Enums;

enum SubscriptionStatus: int
{
    case Teste = 1;
    case Ativa = 2;
    case Inadimplente = 3;
    case Cancelada = 4;

    public function label(): string
    {
        return match ($this) {
            self::Teste => 'Mês grátis',
            self::Ativa => 'Ativa',
            self::Inadimplente => 'Inadimplente',
            self::Cancelada => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Teste => 'blue',
            self::Ativa => 'green',
            self::Inadimplente => 'amber',
            self::Cancelada => 'zinc',
        };
    }

    public function billable(): bool
    {
        return $this === self::Ativa || $this === self::Inadimplente;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label(), 'color' => $case->color(), 'billable' => $case->billable()],
            self::cases()
        );
    }
}
