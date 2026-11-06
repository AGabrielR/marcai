<?php

namespace App\Enums;

enum AnyProfessionalRule: int
{
    case MenosNoDia = 1;
    case OrdemDeExibicao = 2;
    case Revezamento = 3;

    public function label(): string
    {
        return match ($this) {
            self::MenosNoDia => 'Quem tem menos atendimentos no dia',
            self::OrdemDeExibicao => 'Ordem de exibição dos profissionais',
            self::Revezamento => 'Revezamento',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::MenosNoDia => 'Divide o trabalho do dia entre a equipe.',
            self::OrdemDeExibicao => 'Sempre o primeiro livre na ordem que você definiu em Profissionais.',
            self::Revezamento => 'Um de cada vez, na ordem de exibição, a cada agendamento sem preferência.',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(fn (self $rule) => [
            'value' => $rule->value,
            'label' => $rule->label(),
            'description' => $rule->description(),
        ], self::cases());
    }
}
