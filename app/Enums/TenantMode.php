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
                'club' => [
                    'intro' => 'O cliente paga por mês e usa os serviços do plano sem pagar cada atendimento.',
                    'name_placeholder' => 'Unha em dia, Barba toda semana...',
                    'description_placeholder' => 'Aparece para o cliente na página de agendamento. Ex: 4 manicures por mês, com prioridade na agenda.',
                    'count_option' => 'Um número de vezes por mês',
                    'count_example' => 'Ex: 4 manicures por mês',
                    'unlimited_hint' => 'Quantas vezes quiser no mês',
                    'count_label' => 'Vezes por mês',
                    'count_suffix' => 'vezes',
                    'per_month' => 'vezes por mês',
                    'outside' => 'Fora dos dias e horários escolhidos, o cliente agenda normalmente e paga o atendimento avulso.',
                    'time_rule' => 'O atendimento precisa começar e terminar dentro desse horário. Em branco, vale o dia todo.',
                    'covered_title' => 'Serviços cobertos',
                    'covered_hint' => 'Só esses serviços entram na assinatura. Os outros continuam cobrados normalmente.',
                    'covered_empty' => 'Cadastre um serviço antes de criar o plano.',
                    'used' => 'usos',
                    'visit' => 'atendimento',
                ],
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
                'club' => [
                    'intro' => 'O cliente paga por mês e recebe os produtos do plano sem pagar cada pedido.',
                    'name_placeholder' => 'Pão da semana, Bolo do mês...',
                    'description_placeholder' => 'Aparece para o cliente na página de pedido. Ex: 4 pães por mês, com entrega inclusa.',
                    'count_option' => 'Um número de itens por mês',
                    'count_example' => 'Ex: 4 bolos por mês',
                    'unlimited_hint' => 'Quantos itens quiser no mês',
                    'count_label' => 'Itens por mês',
                    'count_suffix' => 'itens',
                    'per_month' => 'itens por mês',
                    'outside' => 'Fora dos dias e horários escolhidos, o cliente faz o pedido normalmente e paga avulso.',
                    'time_rule' => 'A janela do pedido precisa começar e terminar dentro desse horário. Em branco, vale o dia todo.',
                    'covered_title' => 'Produtos cobertos',
                    'covered_hint' => 'Só esses produtos entram na assinatura, um item por unidade. Os outros continuam cobrados normalmente.',
                    'covered_empty' => 'Cadastre um produto antes de criar o plano.',
                    'used' => 'itens',
                    'visit' => 'pedido',
                ],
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
