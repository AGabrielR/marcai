<?php

namespace App\Support;

use App\Models\Tenant;

class TenantModules
{
    public const LIST = [
        'club' => [
            'label' => 'Assinaturas',
            'description' => 'Planos mensais para o cliente fiel. Desligado, o menu e o convite na sua página somem.',
        ],
        'promotions' => [
            'label' => 'Promoções',
            'description' => 'Descontos por período e cupons. Desligado, nenhuma promoção é aplicada e o selo some da sua página.',
        ],
        'announcements' => [
            'label' => 'Comunicados para a equipe',
            'description' => 'Recados para quem trabalha com você. Os avisos do Marcaí continuam chegando.',
        ],
        'payments' => [
            'label' => 'A receber',
            'description' => 'A lista do que foi feito e ainda não foi pago, com o aviso diário. Dá para marcar pagamento no detalhe do mesmo jeito.',
        ],
        'reviews' => [
            'label' => 'Avaliações',
            'description' => 'O convite para avaliar depois do atendimento e a tela de avaliações.',
        ],
        'assistant' => [
            'label' => 'Marcaí IA',
            'description' => 'O agente que configura o sistema com você: monta serviços, horários, equipe, cores e até importa a agenda que você já tem, a partir do que você escreve ou fotografa. Tudo passa pela sua confirmação.',
        ],
    ];

    public static function keys(): array
    {
        return array_keys(self::LIST);
    }

    public static function states(Tenant $tenant): array
    {
        return collect(self::keys())->mapWithKeys(fn (string $key) => [$key => $tenant->usesModule($key)])->all();
    }

    public static function options(Tenant $tenant): array
    {
        return collect(self::LIST)
            ->map(fn (array $module, string $key) => $module + ['key' => $key, 'enabled' => $tenant->usesModule($key)])
            ->values()
            ->all();
    }
}
