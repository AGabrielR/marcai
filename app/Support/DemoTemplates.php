<?php

namespace App\Support;

use App\Enums\TenantMode;

class DemoTemplates
{
    public const WEEKDAYS = [1, 2, 3, 4, 5];

    public static function all(): array
    {
        $workweek = [[self::WEEKDAYS, '09:00', '19:00'], [[6], '08:00', '17:00']];

        return [
            'barbearia' => [
                'label' => 'Barbearia',
                'segment' => 'Barbearia',
                'mode' => TenantMode::Servicos,
                'color' => '#B45309',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Corte masculino', 'Máquina e tesoura, com acabamento na navalha.', 40, 1],
                    ['Barba', 'Toalha quente, navalha e hidratação.', 30, 1],
                    ['Corte e barba', 'O combo completo.', 65, 2],
                    ['Pezinho', 'Acabamento entre um corte e outro.', 15, 1],
                    ['Sobrancelha', 'Limpeza na navalha ou na pinça.', 15, 1],
                ],
            ],
            'salao' => [
                'label' => 'Salão de beleza',
                'segment' => 'Salão de beleza',
                'mode' => TenantMode::Servicos,
                'color' => '#BE185D',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Corte feminino', 'Lavagem, corte e finalização.', 80, 2],
                    ['Escova', 'Modelagem com secador e escova.', 50, 1],
                    ['Hidratação', 'Tratamento com máscara e finalização.', 70, 2],
                    ['Coloração', 'Tintura completa.', 150, 4],
                    ['Progressiva', 'Alisamento com finalização.', 220, 6],
                ],
            ],
            'unhas' => [
                'label' => 'Manicure e unhas',
                'segment' => 'Manicure e pedicure',
                'mode' => TenantMode::Servicos,
                'color' => '#DB2777',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Manicure', 'Cutícula, lixa e esmaltação.', 30, 1],
                    ['Pedicure', 'Cuidado completo dos pés.', 35, 2],
                    ['Mão e pé', 'Manicure e pedicure no mesmo horário.', 60, 3],
                    ['Alongamento em gel', 'Aplicação completa.', 150, 4],
                    ['Manutenção do gel', 'Até 21 dias da aplicação.', 90, 3],
                ],
            ],
            'estetica' => [
                'label' => 'Estética e sobrancelhas',
                'segment' => 'Estética',
                'mode' => TenantMode::Servicos,
                'color' => '#9D174D',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Design de sobrancelha', 'Com pinça e linha.', 40, 1],
                    ['Design com henna', 'Design e coloração com henna.', 55, 2],
                    ['Limpeza de pele', 'Limpeza profunda com extração.', 120, 3],
                    ['Lash lifting', 'Curvatura e tintura dos cílios.', 110, 3],
                    ['Depilação de buço', 'Com cera.', 20, 1],
                ],
            ],
            'cilios' => [
                'label' => 'Cílios (lash designer)',
                'segment' => 'Extensão de cílios',
                'mode' => TenantMode::Servicos,
                'color' => '#86198F',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Extensão fio a fio', 'Aplicação completa, efeito natural.', 150, 4],
                    ['Volume brasileiro', 'Aplicação completa com fios em Y.', 170, 4],
                    ['Volume russo', 'Aplicação completa com leques feitos à mão.', 200, 5],
                    ['Manutenção', 'Até 21 dias depois da aplicação.', 100, 3],
                    ['Lash lifting', 'Curvatura e tintura dos fios naturais.', 120, 3],
                    ['Remoção', 'Retirada segura da extensão.', 40, 1],
                ],
            ],
            'personal' => [
                'label' => 'Personal trainer e estúdio',
                'segment' => 'Treino personalizado',
                'mode' => TenantMode::Servicos,
                'color' => '#EA580C',
                'slot_interval' => 60,
                'hours' => [[self::WEEKDAYS, '06:00', '12:00'], [self::WEEKDAYS, '15:00', '21:00'], [[6], '07:00', '11:00']],
                'items' => [
                    ['Aula avulsa', 'Treino individual de 1 hora.', 80, 1],
                    ['Avaliação física', 'Medidas, testes e plano de treino.', 120, 1],
                    ['Aula em dupla', 'Treino de 1 hora para duas pessoas.', 120, 1],
                ],
            ],
            'pet' => [
                'label' => 'Banho e tosa',
                'segment' => 'Banho e tosa',
                'mode' => TenantMode::Servicos,
                'color' => '#0EA5E9',
                'slot_interval' => 30,
                'hours' => [[self::WEEKDAYS, '08:00', '18:00'], [[6], '08:00', '14:00']],
                'items' => [
                    ['Banho (porte pequeno)', 'Banho, secagem, unhas e ouvidos.', 50, 2],
                    ['Banho (porte médio)', 'Banho, secagem, unhas e ouvidos.', 70, 2],
                    ['Banho e tosa higiênica', 'Banho completo e tosa das áreas íntimas e patas.', 80, 3],
                    ['Tosa completa', 'Banho e tosa na máquina ou na tesoura.', 110, 4],
                ],
            ],
            'confeitaria' => [
                'label' => 'Confeitaria e doces',
                'segment' => 'Bolos e doces sob encomenda',
                'mode' => TenantMode::Produtos,
                'color' => '#C2410C',
                'slot_interval' => 60,
                'hours' => [[[2, 3, 4, 5], '09:00', '18:00'], [[6], '09:00', '14:00']],
                'delivery_fee' => 10,
                'min_notice' => 1440,
                'items' => [
                    ['Bolo de pote', 'Recheios variados.', 12, 1],
                    ['Cento de brigadeiros', 'Brigadeiro tradicional.', 120, 1],
                    ['Bolo de aniversário (1 kg)', 'Massa e recheio à escolha.', 95, 1],
                    ['Torta de limão', 'Serve 10 fatias.', 70, 1],
                    ['Caixa com 6 brownies', 'Brownie de chocolate meio amargo.', 42, 1],
                ],
            ],
            'marmitas' => [
                'label' => 'Marmitas e salgados',
                'segment' => 'Marmitas e salgados',
                'mode' => TenantMode::Produtos,
                'color' => '#15803D',
                'slot_interval' => 60,
                'hours' => [[self::WEEKDAYS, '10:00', '14:00'], [self::WEEKDAYS, '17:00', '20:00']],
                'delivery_fee' => 6,
                'min_notice' => 120,
                'items' => [
                    ['Marmita tradicional', 'Arroz, feijão, carne do dia e salada.', 22, 1],
                    ['Marmita fit', 'Frango grelhado, arroz integral e legumes.', 26, 1],
                    ['Cento de salgados fritos', 'Coxinha, kibe e bolinha de queijo.', 85, 1],
                    ['Kit 5 marmitas congeladas', 'Para a semana inteira.', 105, 1],
                ],
            ],
        ];
    }

    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $key): array
    {
        return self::all()[$key] ?? self::all()['barbearia'];
    }

    public static function options(): array
    {
        return collect(self::all())
            ->map(fn (array $template, string $key) => [
                'value' => $key,
                'label' => $template['label'],
                'products' => $template['mode'] === TenantMode::Produtos,
                'color' => $template['color'],
            ])
            ->values()
            ->all();
    }
}
