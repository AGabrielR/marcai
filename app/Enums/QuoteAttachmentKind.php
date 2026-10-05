<?php

namespace App\Enums;

enum QuoteAttachmentKind: int
{
    case Referencia = 1;
    case Comprovante = 2;
    case Rascunho = 3;

    public function label(): string
    {
        return match ($this) {
            self::Referencia => 'Referência',
            self::Comprovante => 'Comprovante',
            self::Rascunho => 'Rascunho',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
