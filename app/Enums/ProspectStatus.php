<?php

namespace App\Enums;

enum ProspectStatus: int
{
    case Novo = 1;
    case Contatado = 2;
    case Testou = 7;
    case Respondeu = 3;
    case Apresentacao = 4;
    case Fechou = 5;
    case SemInteresse = 6;
    case Invalido = 8;
    case NaoContatar = 9;

    public function label(): string
    {
        return match ($this) {
            self::Novo => 'Para contatar',
            self::Contatado => 'Mensagem enviada',
            self::Testou => 'Testou a página',
            self::Respondeu => 'Respondeu',
            self::Apresentacao => 'Apresentação marcada',
            self::Fechou => 'Virou cliente',
            self::SemInteresse => 'Sem interesse',
            self::Invalido => 'Contato inválido',
            self::NaoContatar => 'Pediu para não receber',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Novo => 'zinc',
            self::Contatado => 'blue',
            self::Testou => 'teal',
            self::Respondeu, self::Apresentacao => 'amber',
            self::Fechou => 'green',
            self::SemInteresse => 'red',
            self::Invalido => 'zinc',
            self::NaoContatar => 'red',
        };
    }

    public function open(): bool
    {
        return ! in_array($this, [self::Fechou, self::SemInteresse, self::Invalido, self::NaoContatar], true);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label(), 'color' => $case->color()],
            self::cases()
        );
    }
}
