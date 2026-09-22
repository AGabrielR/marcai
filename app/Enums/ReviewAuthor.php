<?php

namespace App\Enums;

enum ReviewAuthor: int
{
    case Cliente = 1;
    case Tenant = 2;

    public function label(): string
    {
        return match ($this) {
            self::Cliente => 'Quem agendou',
            self::Tenant => 'Dono do negócio',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label()],
            self::cases()
        );
    }
}
