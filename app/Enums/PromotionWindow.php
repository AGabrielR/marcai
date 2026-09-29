<?php

namespace App\Enums;

enum PromotionWindow: int
{
    case Agendamento = 1;
    case Atendimento = 2;

    public function label(): string
    {
        return match ($this) {
            self::Agendamento => 'Quem agenda no período',
            self::Atendimento => 'Quem marca para o período',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Agendamento => 'Vale para quem faz o agendamento ou o pedido dentro das datas, seja qual for o dia do atendimento.',
            self::Atendimento => 'Vale para atendimento ou entrega que acontece dentro das datas, não importa quando foi marcado.',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => ['value' => $case->value, 'label' => $case->label(), 'description' => $case->description()],
            self::cases()
        );
    }
}
