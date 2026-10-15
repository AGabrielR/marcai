<?php

namespace App\Support;

use App\Models\Tenant;

class WhatsAppTemplates
{
    public const KINDS = [
        'remarcar_bloqueio', 'remarcado', 'cobranca', 'mensalidade', 'volta',
        'orcamento_pronto', 'orcamento_sinal', 'orcamento_sinal_recebido', 'orcamento_marcado', 'orcamento_rascunho', 'orcamento_recusado',
    ];

    public const QUOTE_KINDS = ['orcamento_pronto', 'orcamento_sinal', 'orcamento_sinal_recebido', 'orcamento_marcado', 'orcamento_rascunho', 'orcamento_recusado'];

    public static function definitions(Tenant $tenant): array
    {
        $orders = $tenant->sellsProducts();
        $slot = $orders ? 'pedido' : 'horário';
        $visit = $orders ? 'pedido' : 'atendimento';
        $who = '{cliente}';

        return [
            'remarcar_bloqueio' => [
                'label' => 'Dia fechado',
                'hint' => 'Sai na tela de Férias e bloqueios, para quem tinha '.$slot.' no dia que você fechou.',
                'default' => "Oi, {$who}! Aqui é da {negocio}. Infelizmente vamos estar fechados no dia {data}{motivo}, e o seu {$slot} das {hora} precisa ser remarcado. Qual outro dia fica bom para você?",
                'placeholders' => ['{cliente}' => 'Nome da pessoa', '{negocio}' => 'Nome do seu negócio', '{data}' => 'Dia fechado', '{hora}' => 'Horário que ela tinha', '{motivo}' => 'Motivo do bloqueio, entre parênteses (vazio se não houver)'],
            ],
            'remarcado' => [
                'label' => ucfirst($slot).' remarcado',
                'hint' => 'Para avisar a pessoa do novo dia e hora depois de remarcar.',
                'default' => "Oi, {$who}! Aqui é da {negocio}. ".($orders ? 'Seu pedido' : 'Seu horário').' foi remarcado para {data} às {hora}. Qualquer coisa é só avisar por aqui.',
                'placeholders' => ['{cliente}' => 'Nome da pessoa', '{negocio}' => 'Nome do seu negócio', '{data}' => 'Nova data', '{hora}' => 'Novo horário'],
            ],
            'cobranca' => [
                'label' => 'Cobrança',
                'hint' => 'Sai em A receber, para cobrar '.($orders ? 'pedido entregue' : 'atendimento concluído').' sem pagamento.',
                'default' => "Oi, {$who}! Aqui é da {negocio}. Passando para lembrar do pagamento de {valor} referente ao {$visit} do dia {data}. Consegue acertar por aqui? Qualquer dúvida é só chamar.",
                'placeholders' => ['{cliente}' => 'Nome da pessoa', '{negocio}' => 'Nome do seu negócio', '{valor}' => 'Valor que falta pagar', '{data}' => 'Dia do '.$visit],
            ],
            'mensalidade' => [
                'label' => 'Mensalidade da assinatura',
                'hint' => 'Sai em Assinaturas → Mensalidades, para cobrar quem assina.',
                'default' => "Oi, {$who}! Aqui é da {negocio}. Passando para lembrar da mensalidade do {plano}, de {valor}, referente a {periodo}. {pagamento} Qualquer dúvida é só chamar.",
                'placeholders' => ['{cliente}' => 'Primeiro nome', '{negocio}' => 'Nome do seu negócio', '{plano}' => 'Nome do plano', '{valor}' => 'Valor da mensalidade', '{periodo}' => 'Mês da assinatura ou o pacote', '{pagamento}' => 'Link do Pix, quando você recebe pelo site, ou um pedido para acertar por aqui'],
            ],
            'volta' => [
                'label' => 'Chamar de volta',
                'hint' => 'Sai em Clientes, para quem não '.($orders ? 'pede' : 'aparece').' faz tempo.',
                'default' => $orders
                    ? "Oi, {$who}! Aqui é da {negocio}. Faz um tempinho que você não pede com a gente e a gente sentiu sua falta. Quer fazer um pedido? {link}"
                    : "Oi, {$who}! Aqui é da {negocio}. Faz um tempinho que você não aparece por aqui e a gente sentiu sua falta. Quer marcar um horário? {link}",
                'placeholders' => ['{cliente}' => 'Primeiro nome', '{negocio}' => 'Nome do seu negócio', '{link}' => 'Link da sua página'],
            ],
            'orcamento_pronto' => [
                'label' => 'Orçamento respondido',
                'hint' => 'Depois que você responde o pedido de orçamento com o valor.',
                'default' => "Oi, {$who}! O orçamento que você pediu em {negocio} está pronto. Veja o valor e escolha ".($orders ? 'o dia' : 'o horário').' por aqui: {link}',
                'placeholders' => self::quotePlaceholders(),
            ],
            'orcamento_sinal' => [
                'label' => 'Orçamento: falta o sinal',
                'hint' => 'Quando a pessoa já marcou e falta pagar o sinal.',
                'default' => "Oi, {$who}! ".($orders ? 'Sua encomenda' : 'Seu horário').' em {negocio} está reservad'.($orders ? 'a' : 'o').'. Para garantir, {instrucao_sinal}: {link}',
                'placeholders' => self::quotePlaceholders() + ['{sinal}' => 'Valor do sinal', '{prazo}' => 'Prazo para pagar o sinal', '{instrucao_sinal}' => 'Como pagar: pelo Pix na página ou mandando o comprovante'],
            ],
            'orcamento_sinal_recebido' => [
                'label' => 'Orçamento: sinal recebido',
                'hint' => 'Depois que o sinal foi confirmado.',
                'default' => "Oi, {$who}! Recebi o seu sinal de {sinal}. ".($orders ? 'Sua encomenda' : 'Seu horário').' em {negocio} está confirmad'.($orders ? 'a' : 'o').'. Os detalhes ficam aqui: {link}',
                'placeholders' => self::quotePlaceholders() + ['{sinal}' => 'Valor do sinal'],
            ],
            'orcamento_marcado' => [
                'label' => 'Orçamento: marcado',
                'hint' => 'Quando a pessoa marcou e não há sinal a pagar.',
                'default' => "Oi, {$who}! ".($orders ? 'Sua encomenda' : 'Seu horário').' em {negocio} está marcad'.($orders ? 'a' : 'o').'. Os detalhes ficam aqui: {link}',
                'placeholders' => self::quotePlaceholders(),
            ],
            'orcamento_rascunho' => [
                'label' => $orders ? 'Orçamento: esboço enviado' : 'Orçamento: rascunho enviado',
                'hint' => 'Quando você manda o '.($orders ? 'esboço' : 'rascunho').' para aprovar.',
                'default' => $orders
                    ? "Oi, {$who}! Preparei o esboço da sua encomenda. Dá uma olhada e me diz se aprova: {link}"
                    : "Oi, {$who}! O rascunho do seu desenho está pronto. Dá uma olhada e me diz se aprova: {link}",
                'placeholders' => self::quotePlaceholders(),
            ],
            'orcamento_recusado' => [
                'label' => 'Orçamento recusado',
                'hint' => 'Quando você recusa o pedido de orçamento.',
                'default' => "Oi, {$who}! Respondi o seu pedido de orçamento em {negocio}: {link}",
                'placeholders' => self::quotePlaceholders(),
            ],
        ];
    }

    protected static function quotePlaceholders(): array
    {
        return ['{cliente}' => 'Primeiro nome', '{negocio}' => 'Nome do seu negócio', '{link}' => 'Link do pedido de orçamento'];
    }

    public static function for(Tenant $tenant, string $kind): string
    {
        $custom = trim((string) (($tenant->whatsapp_templates ?? [])[$kind] ?? ''));

        return $custom !== '' ? $custom : self::definitions($tenant)[$kind]['default'];
    }

    public static function render(Tenant $tenant, string $kind, array $values): string
    {
        return WhatsAppMessage::render(self::for($tenant, $kind), $values);
    }

    public static function normalize(Tenant $tenant, array $templates): ?array
    {
        $definitions = self::definitions($tenant);
        $kept = [];

        foreach (self::KINDS as $kind) {
            $text = trim((string) ($templates[$kind] ?? ''));

            if ($text !== '' && $text !== $definitions[$kind]['default']) {
                $kept[$kind] = $text;
            }
        }

        return $kept === [] ? null : $kept;
    }

    public static function forSettings(Tenant $tenant, bool $quotes): array
    {
        return collect(self::definitions($tenant))
            ->reject(fn ($definition, $kind) => ! $quotes && in_array($kind, self::QUOTE_KINDS, true))
            ->map(fn ($definition, $kind) => [
                'key' => $kind,
                'label' => $definition['label'],
                'hint' => $definition['hint'],
                'default' => $definition['default'],
                'text' => self::for($tenant, $kind),
                'placeholders' => collect($definition['placeholders'])->map(fn ($label, $token) => ['token' => $token, 'label' => $label])->values()->all(),
                'example' => self::example($tenant, $kind),
            ])
            ->values()
            ->all();
    }

    public static function example(Tenant $tenant, string $kind): array
    {
        $date = now($tenant->timezone)->addDays(2)->format('d/m/Y');

        return [
            '{cliente}' => in_array($kind, ['remarcar_bloqueio', 'remarcado', 'cobranca'], true) ? 'Marina Alves' : 'Marina',
            '{negocio}' => $tenant->name,
            '{data}' => $date,
            '{hora}' => '14:00',
            '{motivo}' => ' (Feriado)',
            '{valor}' => 'R$ 120,00',
            '{plano}' => 'Plano mensal',
            '{periodo}' => now($tenant->timezone)->format('d/m').' a '.now($tenant->timezone)->addMonthNoOverflow()->subDay()->format('d/m'),
            '{pagamento}' => 'Para pagar pelo Pix agora: '.$tenant->url.'/clube/mensalidade/...',
            '{link}' => $tenant->url.(in_array($kind, self::QUOTE_KINDS, true) ? '/orcamento/...' : ''),
            '{sinal}' => 'R$ 100,00',
            '{prazo}' => $date.' às 18:00',
            '{instrucao_sinal}' => 'mande o sinal de R$ 100,00 pelo Pix até '.$date.' às 18:00 e envie o comprovante por aqui',
        ];
    }
}
