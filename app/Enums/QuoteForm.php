<?php

namespace App\Enums;

enum QuoteForm: int
{
    case Geral = 1;
    case Tatuagem = 2;

    public const BODY_PARTS = ['Braço', 'Antebraço', 'Mão', 'Perna', 'Panturrilha', 'Costas', 'Costela', 'Peito', 'Pescoço', 'Outro'];

    public const SIZES = ['Até 5 cm', '5 a 10 cm', '10 a 20 cm', 'Maior ou fechamento'];

    public const COLORS = ['Preto e cinza', 'Colorida'];

    public function label(): string
    {
        return match ($this) {
            self::Geral => 'Sim, com descrição e fotos',
            self::Tatuagem => 'Sim, com as perguntas de tatuagem',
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
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
