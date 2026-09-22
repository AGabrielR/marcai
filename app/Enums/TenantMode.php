<?php

namespace App\Enums;

enum TenantMode: int
{
    case Servicos = 1;
    case Produtos = 2;

    public function label(): string
    {
        return match ($this) {
            self::Servicos => 'Serviços',
            self::Produtos => 'Produtos',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Servicos => 'Agenda por horário: barbearia, manicure, personal.',
            self::Produtos => 'Encomenda com retirada ou entrega: confeitaria, marmitas, artesanato.',
        };
    }

    public function labels(): array
    {
        return match ($this) {
            self::Servicos => [
                'catalog' => 'Serviços',
                'catalog_singular' => 'Serviço',
                'booking' => 'Agendamentos',
                'booking_singular' => 'Agendamento',
                'agenda' => 'Agenda do dia',
                'new_booking' => 'Novo agendamento',
                'catalog_empty' => 'Nenhum serviço cadastrado',
                'pick_catalog' => 'Escolha o serviço',
                'window' => 'Horário',
                'customer' => 'Cliente',
            ],
            self::Produtos => [
                'catalog' => 'Produtos',
                'catalog_singular' => 'Produto',
                'booking' => 'Pedidos',
                'booking_singular' => 'Pedido',
                'agenda' => 'Pedidos do dia',
                'new_booking' => 'Novo pedido',
                'catalog_empty' => 'Nenhum produto cadastrado',
                'pick_catalog' => 'Monte seu pedido',
                'window' => 'Janela de entrega',
                'customer' => 'Cliente',
            ],
        };
    }

    public function isProducts(): bool
    {
        return $this === self::Produtos;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(
            fn (self $case) => [
                'value' => $case->value,
                'label' => $case->label(),
                'description' => $case->description(),
            ],
            self::cases()
        );
    }
}
