<?php

namespace App\Enums;

enum UserRole: int
{
    case Admin = 1;
    case Cliente = 2;
    case Vendedor = 3;
    case Funcionario = 4;

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Cliente => 'Cliente',
            self::Vendedor => 'Vendedor',
            self::Funcionario => 'Funcionário',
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
