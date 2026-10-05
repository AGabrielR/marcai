<?php

namespace App\Enums;

enum ServicePlace: int
{
    case NoLocal = 1;
    case Domicilio = 2;
    case Escolha = 3;

    public function label(): string
    {
        return match ($this) {
            self::NoLocal => 'No local',
            self::Domicilio => 'Na casa do cliente',
            self::Escolha => 'O cliente escolhe',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::NoLocal => 'O cliente vem até você. É como funciona hoje.',
            self::Domicilio => 'Sempre a domicílio: a página pede a região e o endereço.',
            self::Escolha => 'Na página aparece “No local” ou “Na minha casa”.',
        };
    }

    public function allowsHome(): bool
    {
        return $this !== self::NoLocal;
    }

    public function allowsPlace(): bool
    {
        return $this !== self::Domicilio;
    }

    public static function options(): array
    {
        return array_map(fn (self $place) => ['value' => $place->value, 'label' => $place->label(), 'hint' => $place->hint()], self::cases());
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
