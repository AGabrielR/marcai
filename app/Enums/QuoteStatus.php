<?php

namespace App\Enums;

enum QuoteStatus: int
{
    case Novo = 1;
    case Respondido = 2;
    case Agendado = 3;
    case Recusado = 4;
    case AguardandoSinal = 5;
    case ConferirComprovante = 6;
    case FazerRascunho = 7;
    case RascunhoEnviado = 8;

    public function label(): string
    {
        return match ($this) {
            self::Novo => 'Novo',
            self::Respondido => 'Respondido',
            self::AguardandoSinal => 'Aguardando sinal',
            self::ConferirComprovante => 'Conferir comprovante',
            self::FazerRascunho => 'Fazer rascunho',
            self::RascunhoEnviado => 'Rascunho enviado',
            self::Agendado => 'Pronto para a sessão',
            self::Recusado => 'Recusado',
        };
    }

    public function labelFor(bool $orders): string
    {
        if (! $orders) {
            return $this->label();
        }

        return match ($this) {
            self::FazerRascunho => 'Fazer esboço',
            self::RascunhoEnviado => 'Esboço enviado',
            self::Agendado => 'Encomenda marcada',
            default => $this->label(),
        };
    }

    public function publicLabel(): string
    {
        return match ($this) {
            self::Novo => 'Aguardando o orçamento',
            self::Respondido => 'Orçamento respondido',
            self::AguardandoSinal => 'Aguardando o sinal',
            self::ConferirComprovante => 'Comprovante em conferência',
            self::FazerRascunho => 'Rascunho em preparo',
            self::RascunhoEnviado => 'Rascunho para aprovar',
            self::Agendado => 'Horário marcado',
            self::Recusado => 'Pedido não atendido',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Novo => 'amber',
            self::Respondido => 'blue',
            self::AguardandoSinal => 'amber',
            self::ConferirComprovante => 'red',
            self::FazerRascunho => 'teal',
            self::RascunhoEnviado => 'blue',
            self::Agendado => 'green',
            self::Recusado => 'zinc',
        };
    }

    public function open(): bool
    {
        return in_array($this, [self::Novo, self::Respondido, self::AguardandoSinal, self::ConferirComprovante], true);
    }

    public function draftStage(): bool
    {
        return in_array($this, [self::FazerRascunho, self::RascunhoEnviado], true);
    }

    public function scheduled(): bool
    {
        return $this === self::Agendado || $this->draftStage();
    }

    public function holdsDeposit(): bool
    {
        return in_array($this, [self::AguardandoSinal, self::ConferirComprovante], true);
    }

    public static function ordered(): array
    {
        return [self::Novo, self::Respondido, self::AguardandoSinal, self::ConferirComprovante, self::FazerRascunho, self::RascunhoEnviado, self::Agendado, self::Recusado];
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
