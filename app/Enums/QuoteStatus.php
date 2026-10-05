<?php

namespace App\Enums;

enum QuoteStatus: int
{
    case Novo = 1;
    case Respondido = 2;
    case Agendado = 3;
    case Recusado = 4;

    public function label(): string
    {
        return match ($this) {
            self::Novo => 'Novo',
            self::Respondido => 'Respondido',
            self::Agendado => 'Agendado',
            self::Recusado => 'Recusado',
        };
    }

    public function publicLabel(): string
    {
        return match ($this) {
            self::Novo => 'Aguardando o orçamento',
            self::Respondido => 'Orçamento respondido',
            self::Agendado => 'Horário marcado',
            self::Recusado => 'Pedido não atendido',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Novo => 'amber',
            self::Respondido => 'blue',
            self::Agendado => 'green',
            self::Recusado => 'zinc',
        };
    }

    public function open(): bool
    {
        return in_array($this, [self::Novo, self::Respondido], true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
