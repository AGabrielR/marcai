<?php

namespace App\Enums;

enum QuoteForm: int
{
    case Geral = 1;
    case Tatuagem = 2;
    case Bolo = 3;

    public const BODY_PARTS = ['Braço', 'Antebraço', 'Mão', 'Perna', 'Panturrilha', 'Costas', 'Costela', 'Peito', 'Pescoço', 'Outro'];

    public const SIZES = ['Até 5 cm', '5 a 10 cm', '10 a 20 cm', 'Maior ou fechamento'];

    public const COLORS = ['Preto e cinza', 'Colorida'];

    public const OCCASIONS = ['Aniversário', 'Casamento', 'Chá de bebê ou revelação', 'Batizado', 'Empresa', 'Outra'];

    public const GUESTS = ['Até 15 pessoas', '15 a 30', '30 a 60', '60 a 100', 'Mais de 100'];

    public function label(): string
    {
        return match ($this) {
            self::Geral => 'Sim, com descrição e fotos',
            self::Tatuagem => 'Sim, com as perguntas de tatuagem',
            self::Bolo => 'Sim, com as perguntas de bolo personalizado',
        };
    }

    public function questions(): array
    {
        return match ($this) {
            self::Geral => [],
            self::Tatuagem => [
                ['key' => 'body_part', 'label' => 'Onde no corpo?', 'options' => self::BODY_PARTS],
                ['key' => 'size', 'label' => 'Tamanho aproximado', 'options' => self::SIZES],
                ['key' => 'color', 'label' => 'Cor', 'options' => self::COLORS],
            ],
            self::Bolo => [
                ['key' => 'event_date', 'label' => 'Para quando é?', 'type' => 'date'],
                ['key' => 'occasion', 'label' => 'Qual a ocasião?', 'options' => self::OCCASIONS],
                ['key' => 'guests', 'label' => 'Para quantas pessoas?', 'options' => self::GUESTS],
            ],
        };
    }

    public function ideaPlaceholder(): string
    {
        return match ($this) {
            self::Tatuagem => 'Ex.: uma rosa em traço fino, com folhas, subindo pelo antebraço',
            self::Bolo => 'Ex.: massa de chocolate, recheio de brigadeiro com morango, tema Frozen em tons de azul e lilás',
            self::Geral => 'Conte o que você quer, com o máximo de detalhes',
        };
    }

    public function forOrders(): bool
    {
        return $this !== self::Tatuagem;
    }

    public function forServices(): bool
    {
        return $this !== self::Bolo;
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(?bool $orders = null): array
    {
        $cases = array_filter(self::cases(), fn (self $case) => match ($orders) {
            true => $case->forOrders(),
            false => $case->forServices(),
            null => true,
        });

        return array_values(array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], $cases));
    }
}
