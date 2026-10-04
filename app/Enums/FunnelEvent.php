<?php

namespace App\Enums;

enum FunnelEvent: int
{
    case Visita = 1;
    case CliqueApresentacao = 2;
    case CliqueWhatsapp = 3;
    case ApresentacaoMarcada = 4;
    case PaginaPedida = 5;

    public function label(): string
    {
        return match ($this) {
            self::Visita => 'Visitas',
            self::CliqueApresentacao => 'Cliques em apresentação',
            self::CliqueWhatsapp => 'Cliques no WhatsApp',
            self::ApresentacaoMarcada => 'Apresentações marcadas',
            self::PaginaPedida => 'Páginas grátis pedidas',
        };
    }

    public function key(): string
    {
        return match ($this) {
            self::Visita => 'visita',
            self::CliqueApresentacao => 'clique_apresentacao',
            self::CliqueWhatsapp => 'clique_whatsapp',
            self::ApresentacaoMarcada => 'apresentacao_marcada',
            self::PaginaPedida => 'pagina_pedida',
        };
    }

    public static function fromBrowser(string $key): ?self
    {
        return collect([self::Visita, self::CliqueApresentacao, self::CliqueWhatsapp])
            ->first(fn (self $event) => $event->key() === $key);
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
