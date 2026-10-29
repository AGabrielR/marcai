<?php

namespace App\Support;

use App\Enums\QuoteForm;
use App\Enums\ServicePlace;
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
                'example' => 'marcar um corte',
                'segment' => 'Barbearia',
                'mode' => TenantMode::Servicos,
                'color' => '#B45309',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Corte masculino', 'Máquina e tesoura, com acabamento na navalha.', 40, 1, 'barbearia-corte'],
                    ['Barba', 'Toalha quente, navalha e hidratação.', 30, 1, 'barbearia-barba'],
                    ['Corte e barba', 'O combo completo.', 65, 2, 'barbearia-corte-barba'],
                    ['Pezinho', 'Acabamento entre um corte e outro.', 15, 1, 'barbearia-pezinho'],
                    ['Sobrancelha', 'Limpeza na navalha ou na pinça.', 15, 1, 'barbearia-sobrancelha'],
                ],
            ],
            'salao' => [
                'label' => 'Salão de beleza',
                'example' => 'marcar uma escova',
                'segment' => 'Salão de beleza',
                'mode' => TenantMode::Servicos,
                'color' => '#BE185D',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Corte feminino', 'Lavagem, corte e finalização.', 80, 2, 'salao-corte'],
                    ['Escova', 'Modelagem com secador e escova.', 50, 1, 'salao-escova'],
                    ['Hidratação', 'Tratamento com máscara e finalização.', 70, 2, 'salao-hidratacao'],
                    ['Coloração', 'Tintura completa.', 150, 4, 'salao-coloracao'],
                    ['Progressiva', 'Alisamento com finalização.', 220, 6, 'salao-progressiva'],
                ],
            ],
            'unhas-domicilio' => [
                'label' => 'Manicure a domicílio',
                'example' => 'marcar a manicure em casa',
                'segment' => 'Manicure a domicílio',
                'mode' => TenantMode::Servicos,
                'color' => '#DB2777',
                'slot_interval' => 30,
                'min_notice' => 120,
                'hours' => [[self::WEEKDAYS, '08:00', '19:00'], [[6], '08:00', '16:00']],
                'place' => ServicePlace::Domicilio,
                'areas' => [
                    ['Bairros próximos', 20, null],
                    ['Centro', 30, null],
                    ['Bairros mais distantes', 45, 10],
                ],
                'items' => [
                    ['Manicure em casa', 'Cutícula, lixa e esmaltação, no conforto da sua casa.', 40, 2, 'unhas-manicure'],
                    ['Pedicure em casa', 'Cuidado completo dos pés, sem sair de casa.', 45, 2, 'unhas-pedicure'],
                    ['Mão e pé em casa', 'Manicure e pedicure no mesmo horário.', 80, 3, 'unhas-mao-pe'],
                    ['Manutenção do gel', 'Até 21 dias da aplicação.', 100, 3, 'unhas-manutencao'],
                ],
            ],
            'unhas' => [
                'label' => 'Manicure e unhas',
                'example' => 'marcar a manicure',
                'segment' => 'Manicure e pedicure',
                'mode' => TenantMode::Servicos,
                'color' => '#DB2777',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Manicure', 'Cutícula, lixa e esmaltação.', 30, 1, 'unhas-manicure'],
                    ['Pedicure', 'Cuidado completo dos pés.', 35, 2, 'unhas-pedicure'],
                    ['Mão e pé', 'Manicure e pedicure no mesmo horário.', 60, 3, 'unhas-mao-pe'],
                    ['Alongamento em gel', 'Aplicação completa.', 150, 4, 'unhas-gel'],
                    ['Manutenção do gel', 'Até 21 dias da aplicação.', 90, 3, 'unhas-manutencao'],
                ],
            ],
            'estetica' => [
                'label' => 'Estética e sobrancelhas',
                'example' => 'marcar a sobrancelha',
                'segment' => 'Estética',
                'mode' => TenantMode::Servicos,
                'color' => '#9D174D',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Design de sobrancelha', 'Com pinça e linha.', 40, 1, 'estetica-sobrancelha'],
                    ['Design com henna', 'Design e coloração com henna.', 55, 2, 'estetica-henna'],
                    ['Limpeza de pele', 'Limpeza profunda com extração.', 120, 3, 'estetica-limpeza'],
                    ['Lash lifting', 'Curvatura e tintura dos cílios.', 110, 3, 'cilios-lash-lifting'],
                    ['Depilação de buço', 'Com cera.', 20, 1, 'estetica-buco'],
                ],
            ],
            'cilios' => [
                'label' => 'Cílios (lash designer)',
                'example' => 'marcar a manutenção dos cílios',
                'segment' => 'Extensão de cílios',
                'mode' => TenantMode::Servicos,
                'color' => '#86198F',
                'slot_interval' => 30,
                'hours' => $workweek,
                'items' => [
                    ['Extensão fio a fio', 'Aplicação completa, efeito natural.', 150, 4, 'cilios-fio-a-fio'],
                    ['Volume brasileiro', 'Aplicação completa com fios em Y.', 170, 4, 'cilios-volume-brasileiro'],
                    ['Volume russo', 'Aplicação completa com leques feitos à mão.', 200, 5, 'cilios-volume-russo'],
                    ['Manutenção', 'Até 21 dias depois da aplicação.', 100, 3, 'cilios-manutencao'],
                    ['Lash lifting', 'Curvatura e tintura dos fios naturais.', 120, 3, 'cilios-lash-lifting'],
                    ['Remoção', 'Retirada segura da extensão.', 40, 1, 'cilios-remocao'],
                ],
            ],
            'personal' => [
                'label' => 'Personal trainer e estúdio',
                'example' => 'marcar uma aula',
                'segment' => 'Treino personalizado',
                'mode' => TenantMode::Servicos,
                'color' => '#EA580C',
                'slot_interval' => 60,
                'hours' => [[self::WEEKDAYS, '06:00', '12:00'], [self::WEEKDAYS, '15:00', '21:00'], [[6], '07:00', '11:00']],
                'items' => [
                    ['Aula avulsa', 'Treino individual de 1 hora.', 80, 1, 'personal-aula'],
                    ['Avaliação física', 'Medidas, testes e plano de treino.', 120, 1, 'personal-avaliacao'],
                    ['Aula em dupla', 'Treino de 1 hora para duas pessoas.', 120, 1, 'personal-dupla'],
                ],
            ],
            'crossfit' => [
                'label' => 'Crossfit e funcional',
                'example' => 'marcar a sua aula',
                'segment' => 'Crossfit e treino funcional',
                'mode' => TenantMode::Servicos,
                'color' => '#E11D48',
                'slot_interval' => 60,
                'hours' => [[self::WEEKDAYS, '06:00', '10:00'], [self::WEEKDAYS, '17:00', '21:00'], [[6], '08:00', '10:00']],
                'items' => [
                    ['WOD (aula de crossfit)', 'Aula de 1 hora com coach: aquecimento, técnica e o treino do dia.', 50, 1, 'crossfit-wod', null, 15],
                    ['Funcional em grupo', 'Treino funcional de 1 hora, para todos os níveis.', 40, 1, 'crossfit-funcional', null, 12],
                    ['Aula experimental', 'A primeira aula para conhecer o box, sem custo.', 0, 1, 'crossfit-experimental', null, 15],
                    ['Personal no box', 'Treino individual de 1 hora com coach.', 120, 1, 'crossfit-personal'],
                ],
            ],
            'academia' => [
                'label' => 'Academia',
                'example' => 'garantir a sua vaga na aula',
                'segment' => 'Academia',
                'mode' => TenantMode::Servicos,
                'color' => '#7C3AED',
                'slot_interval' => 60,
                'hours' => [[self::WEEKDAYS, '06:00', '10:00'], [self::WEEKDAYS, '17:00', '22:00'], [[6], '08:00', '12:00']],
                'items' => [
                    ['Spinning', 'Aula de bike de 1 hora, com professor e música. Diária para quem não é aluno.', 30, 1, 'academia-spinning', null, 20],
                    ['Ritmos', 'Aula de dança de 1 hora: zumba, forró e o que estiver tocando. Diária para quem não é aluno.', 30, 1, 'academia-ritmos', null, 25],
                    ['Aula de barra em grupo', 'Treino de força de 1 hora com professor. Diária para quem não é aluno.', 30, 1, 'crossfit-wod', null, 20],
                    ['Funcional em grupo', 'Treino de 1 hora para todos os níveis. Diária para quem não é aluno.', 30, 1, 'crossfit-funcional', null, 15],
                    ['Aula experimental', 'Conheça a academia e faça uma aula sem custo.', 0, 1, 'crossfit-experimental', null, 10],
                    ['Avaliação física', 'Medidas, testes e plano de treino com o professor.', 80, 1, 'personal-avaliacao'],
                    ['Treino com personal', 'Treino individual de 1 hora.', 90, 1, 'personal-aula'],
                ],
            ],
            'pet' => [
                'label' => 'Banho e tosa',
                'example' => 'marcar o banho do pet',
                'segment' => 'Banho e tosa',
                'mode' => TenantMode::Servicos,
                'color' => '#0EA5E9',
                'slot_interval' => 30,
                'hours' => [[self::WEEKDAYS, '08:00', '18:00'], [[6], '08:00', '14:00']],
                'items' => [
                    ['Banho (porte pequeno)', 'Banho, secagem, unhas e ouvidos.', 50, 2, 'pet-banho-pequeno'],
                    ['Banho (porte médio)', 'Banho, secagem, unhas e ouvidos.', 70, 2, 'pet-banho-medio'],
                    ['Banho e tosa higiênica', 'Banho completo e tosa das áreas íntimas e patas.', 80, 3, 'pet-banho-tosa'],
                    ['Tosa completa', 'Banho e tosa na máquina ou na tesoura.', 110, 4, 'pet-tosa'],
                ],
            ],
            'arena' => [
                'label' => 'Arena e quadras',
                'example' => 'reservar uma quadra',
                'segment' => 'Quadras esportivas',
                'mode' => TenantMode::Servicos,
                'color' => '#CA8A04',
                'slot_interval' => 30,
                'hours' => [[self::WEEKDAYS, '06:00', '23:00'], [[6, 0], '07:00', '21:00']],
                'locations' => [
                    ['Quadra 1', 'Areia, coberta'],
                    ['Quadra 2', 'Areia, com iluminação'],
                    ['Quadra 3', 'Areia, com iluminação'],
                ],
                'items' => [
                    ['Quadra por 1 hora', 'Beach tennis, vôlei ou futevôlei, para até 4 pessoas.', 120, 2, 'arena-1h'],
                    ['Quadra por 1h30', 'Beach tennis, vôlei ou futevôlei, para até 4 pessoas.', 170, 3, 'arena-1h30'],
                    ['Quadra por 2 horas', 'Para o jogo com a turma toda.', 220, 4, 'arena-2h'],
                    ['Aula particular de beach tennis', '1 hora com professor, raquete e bolas inclusas.', 100, 2, 'arena-aula-particular'],
                    ['Aula em grupo de beach tennis', '1 hora com professor, por aluno, turma de até 4.', 45, 2, 'arena-aula-grupo', null, 4],
                ],
            ],
            'tatuagem' => [
                'label' => 'Tatuagem e piercing',
                'example' => 'pedir o orçamento da tatuagem',
                'segment' => 'Tatuagem e piercing',
                'mode' => TenantMode::Servicos,
                'color' => '#BE123C',
                'slot_interval' => 30,
                'min_notice' => 240,
                'hours' => [[[2, 3, 4, 5, 6], '10:00', '19:00']],
                'items' => [
                    ['Tatuagem sob medida', 'Conte a sua ideia e mande referências: o estúdio responde com o valor e o tempo, e você escolhe o horário.', null, 8, 'tatuagem-sob-medida', QuoteForm::Tatuagem],
                    ['Flash tattoo', 'Desenho pronto do catálogo do estúdio, em tamanho pequeno.', 250, 4, 'tatuagem-flash'],
                    ['Piercing com joia', 'Lóbulo, hélix, nariz ou septo, com joia de titânio inclusa.', 120, 1, 'piercing-aplicacao'],
                    ['Troca de joia', 'Troca e limpeza do piercing, com a joia escolhida no estúdio.', 40, 1, 'piercing-troca'],
                ],
            ],
            'psicologia' => [
                'label' => 'Psicologia',
                'example' => 'marcar uma sessão',
                'segment' => 'Psicologia',
                'mode' => TenantMode::Servicos,
                'color' => '#7C3AED',
                'slot_interval' => 30,
                'min_notice' => 240,
                'hours' => [[self::WEEKDAYS, '08:00', '12:00'], [self::WEEKDAYS, '14:00', '21:00'], [[6], '08:00', '12:00']],
                'items' => [
                    ['Primeira conversa', 'Para entender o que você procura e combinar o acompanhamento.', 150, 2, 'psicologia-primeira'],
                    ['Sessão individual', '50 minutos, no consultório.', 150, 2, 'psicologia-sessao'],
                    ['Sessão online', '50 minutos por chamada de vídeo, de onde você estiver.', 130, 2, 'psicologia-online'],
                    ['Terapia de casal', '80 minutos, no consultório.', 250, 3, 'psicologia-casal'],
                ],
            ],
            'nutricao' => [
                'label' => 'Nutrição',
                'example' => 'marcar uma consulta',
                'segment' => 'Nutrição',
                'mode' => TenantMode::Servicos,
                'color' => '#16A34A',
                'slot_interval' => 30,
                'min_notice' => 240,
                'hours' => [[self::WEEKDAYS, '08:00', '12:00'], [self::WEEKDAYS, '14:00', '19:00'], [[6], '08:00', '12:00']],
                'items' => [
                    ['Primeira consulta', 'Avaliação, conversa sobre a sua rotina e plano alimentar personalizado.', 220, 2, 'nutricao-primeira'],
                    ['Retorno', 'Medidas, ajuste do plano e acompanhamento, até 45 dias da consulta.', 130, 1, 'nutricao-retorno'],
                    ['Consulta online', 'Por chamada de vídeo, com o plano enviado no seu WhatsApp.', 180, 2, 'nutricao-online'],
                    ['Bioimpedância', 'Composição corporal: gordura, massa muscular e água.', 60, 1, 'nutricao-bioimpedancia'],
                ],
            ],
            'confeitaria' => [
                'label' => 'Confeitaria e doces',
                'example' => 'encomendar um bolo',
                'segment' => 'Bolos e doces sob encomenda',
                'mode' => TenantMode::Produtos,
                'color' => '#C2410C',
                'slot_interval' => 60,
                'hours' => [[[2, 3, 4, 5], '09:00', '18:00'], [[6], '09:00', '14:00']],
                'delivery_fee' => 10,
                'min_notice' => 1440,
                'items' => [
                    ['Bolo personalizado', 'Do seu jeito: tema, sabor e tamanho. Conte como quer e mande fotos de referência, que a gente responde com o valor.', null, 1, 'confeitaria-bolo-personalizado', QuoteForm::Bolo],
                    ['Bolo de pote', 'Recheios variados.', 12, 1, 'confeitaria-bolo-pote'],
                    ['Cento de brigadeiros', 'Brigadeiro tradicional.', 120, 1, 'confeitaria-brigadeiros'],
                    ['Bolo de aniversário (1 kg)', 'Massa e recheio à escolha.', 95, 1, 'confeitaria-bolo-aniversario'],
                    ['Torta de limão', 'Serve 10 fatias.', 70, 1, 'confeitaria-torta-limao'],
                    ['Caixa com 6 brownies', 'Brownie de chocolate meio amargo.', 42, 1, 'confeitaria-brownies'],
                ],
            ],
            'marmitas' => [
                'label' => 'Marmitas e salgados',
                'example' => 'pedir as marmitas da semana',
                'segment' => 'Marmitas e salgados',
                'mode' => TenantMode::Produtos,
                'color' => '#15803D',
                'slot_interval' => 60,
                'hours' => [[self::WEEKDAYS, '10:00', '14:00'], [self::WEEKDAYS, '17:00', '20:00']],
                'delivery_fee' => 6,
                'min_notice' => 120,
                'items' => [
                    ['Marmita tradicional', 'Arroz, feijão, carne do dia e salada.', 22, 1, 'marmitas-tradicional'],
                    ['Marmita fit', 'Frango grelhado, arroz integral e legumes.', 26, 1, 'marmitas-fit'],
                    ['Cento de salgados fritos', 'Coxinha, kibe e bolinha de queijo.', 85, 1, 'marmitas-salgados'],
                    ['Kit 5 marmitas congeladas', 'Para a semana inteira.', 105, 1, 'marmitas-congeladas'],
                ],
            ],
        ];
    }

    public const PHOTO_DIRECTORY = 'demo-photos';

    public static function photoPath(?string $photo): ?string
    {
        if (! $photo || ! is_file(resource_path(self::PHOTO_DIRECTORY.'/'.$photo.'.jpg'))) {
            return null;
        }

        $path = self::PHOTO_DIRECTORY.'/'.$photo.'.jpg';

        if (! \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
            \Illuminate\Support\Facades\Storage::disk('public')->put($path, (string) file_get_contents(resource_path($path)));
        }

        return $path;
    }

    public static function isShared(?string $path): bool
    {
        return $path !== null && str_starts_with($path, self::PHOTO_DIRECTORY.'/');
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
                'example' => $template['example'],
            ])
            ->values()
            ->all();
    }
}
