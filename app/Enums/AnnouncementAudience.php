<?php

namespace App\Enums;

enum AnnouncementAudience: int
{
    case Donos = 1;
    case DonosEEquipe = 2;
    case TodaEquipe = 3;
    case Escolhidos = 4;
    case Vendedores = 5;

    public function label(): string
    {
        return match ($this) {
            self::Donos => 'Donos',
            self::DonosEEquipe => 'Donos e equipe',
            self::TodaEquipe => 'Toda a equipe',
            self::Escolhidos => 'Pessoas escolhidas',
            self::Vendedores => 'Vendedores',
        };
    }

    public function isPlatform(): bool
    {
        return in_array($this, [self::Donos, self::DonosEEquipe, self::Vendedores], true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function platformValues(): array
    {
        return [self::Donos->value, self::DonosEEquipe->value, self::Vendedores->value];
    }

    public static function teamValues(): array
    {
        return [self::TodaEquipe->value, self::Escolhidos->value];
    }

    public static function options(array $values): array
    {
        return array_map(
            fn (int $value) => ['value' => $value, 'label' => self::from($value)->label()],
            $values
        );
    }
}
