<?php

namespace App\Enums;

enum AccessEvent: int
{
    case Entrada = 1;
    case Saida = 2;
    case SenhaErrada = 3;
    case Bloqueio = 4;
    case Recusado = 5;
    case SuporteEntrou = 6;
    case SuporteSaiu = 7;

    public function label(): string
    {
        return match ($this) {
            self::Entrada => 'Entrou',
            self::Saida => 'Saiu',
            self::SenhaErrada => 'Senha errada',
            self::Bloqueio => 'Bloqueado por tentativas',
            self::Recusado => 'Acesso recusado',
            self::SuporteEntrou => 'Suporte entrou no painel',
            self::SuporteSaiu => 'Suporte saiu do painel',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Entrada => 'green',
            self::Saida => 'zinc',
            self::SenhaErrada => 'amber',
            self::Bloqueio, self::Recusado => 'red',
            self::SuporteEntrou, self::SuporteSaiu => 'blue',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
