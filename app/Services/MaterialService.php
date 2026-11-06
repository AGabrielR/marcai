<?php

namespace App\Services;

use App\Support\BrazilianDate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MaterialService
{
    public const DIRECTORY = 'materiais';

    public const MOVED = [
        'conheca-agendamentos' => '/guia/servicos',
        'conheca-pedidos' => '/guia/pedidos',
    ];

    public const CATALOG = [
        'guia-servicos' => [
            'title' => 'Guia do Marcaí · agendamentos',
            'description' => 'Como o sistema funciona, sem preço. Mande o link para o cliente: abre no celular, sempre atualizado, e dá para mandar o link de uma parte só.',
            'link' => '/guia/servicos',
            'public' => true,
        ],
        'guia-pedidos' => [
            'title' => 'Guia do Marcaí · pedidos e encomendas',
            'description' => 'O mesmo guia para confeitaria, padaria e quem vende sob encomenda.',
            'link' => '/guia/pedidos',
            'public' => true,
        ],
        'guia-vendedor' => [
            'title' => 'Guia do vendedor',
            'description' => 'Carteira, comissão, prospecção e cadastro de negócio. Só para quem vende: não encaminhe.',
            'link' => '/admin/guia-do-vendedor',
            'public' => false,
        ],
        'apresentacao-dia' => [
            'title' => 'Apresentação · um dia com o Marcaí',
            'description' => 'A linha do tempo de um dia, com as seções de barbearia, salão e arena. Abra no PowerPoint para as animações.',
            'files' => ['pdf' => 'Marcai-Apresentacao.pdf', 'pptx' => 'Marcai-Apresentacao.pptx'],
            'public' => false,
        ],
        'apresentacao-barbearias' => [
            'title' => 'Apresentação · barbearias',
            'description' => 'A linha do tempo só com telas de barbearia: barbeiro com agenda própria, assinatura da barba e férias.',
            'files' => ['pdf' => 'Marcai-Barbearias.pdf', 'pptx' => 'Marcai-Barbearias.pptx'],
            'public' => false,
        ],
        'apresentacao-saloes' => [
            'title' => 'Apresentação · salões',
            'description' => 'Profissional por especialidade, serviço longo respeitado, pacote de 4 semanas e escova por assinatura.',
            'files' => ['pdf' => 'Marcai-Saloes.pdf', 'pptx' => 'Marcai-Saloes.pptx'],
            'public' => false,
        ],
        'apresentacao-arenas' => [
            'title' => 'Apresentação · arenas e quadras',
            'description' => 'Cada quadra com a própria agenda, reserva paga no Pix e mensalista no horário vazio.',
            'files' => ['pdf' => 'Marcai-Arenas.pdf', 'pptx' => 'Marcai-Arenas.pptx'],
            'public' => false,
        ],
        'apresentacao-agendamentos' => [
            'title' => 'Apresentação · agendamentos',
            'description' => 'Os slides para apresentar ao vivo, com as notas do apresentador no PowerPoint.',
            'files' => ['pdf' => 'Marcai-Agendamentos.pdf', 'pptx' => 'Marcai-Agendamentos.pptx'],
            'public' => false,
        ],
        'apresentacao-pedidos' => [
            'title' => 'Apresentação · pedidos',
            'description' => 'Os slides para confeitaria, padaria e encomendas.',
            'files' => ['pdf' => 'Marcai-Pedidos.pdf', 'pptx' => 'Marcai-Pedidos.pptx'],
            'public' => false,
        ],
        'planos' => [
            'title' => 'Planos e preços',
            'description' => 'Para a conversa de valor. Não publique: preço é conversa no WhatsApp.',
            'files' => ['pdf' => 'Marcai-Planos.pdf', 'pptx' => 'Marcai-Planos.pptx'],
            'public' => false,
        ],
    ];

    public function all(): array
    {
        $disk = Storage::disk('local');

        return collect(self::CATALOG)
            ->map(function (array $material, string $key) use ($disk) {
                if (isset($material['link'])) {
                    return [
                        'key' => $key,
                        'title' => $material['title'],
                        'description' => $material['description'],
                        'link' => url($material['link']),
                        'files' => [],
                        'public_url' => $material['public'] ? url($material['link']) : null,
                    ];
                }

                $files = collect($material['files'])
                    ->filter(fn (string $name) => $disk->exists(self::DIRECTORY.'/'.$name))
                    ->map(fn (string $name, string $type) => [
                        'type' => $type,
                        'label' => $type === 'pptx' ? 'PowerPoint' : 'PDF',
                        'url' => "/admin/materiais/{$key}/{$type}",
                        'size' => $this->size($disk->size(self::DIRECTORY.'/'.$name)),
                        'updated' => BrazilianDate::date(\Carbon\CarbonImmutable::createFromTimestamp($disk->lastModified(self::DIRECTORY.'/'.$name))->setTimezone(config('app.timezone'))),
                    ])
                    ->values();

                return [
                    'key' => $key,
                    'title' => $material['title'],
                    'description' => $material['description'],
                    'link' => null,
                    'files' => $files->all(),
                    'public_url' => $material['public'] && $files->isNotEmpty() ? url("/materiais/{$key}") : null,
                ];
            })
            ->filter(fn (array $material) => isset($material['link']) || $material['files'] !== [])
            ->values()
            ->all();
    }

    public function download(string $key, string $type, bool $inline = false): StreamedResponse
    {
        $name = self::CATALOG[$key]['files'][$type] ?? null;
        $path = $name ? self::DIRECTORY.'/'.$name : null;

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $mime = $type === 'pptx'
            ? 'application/vnd.openxmlformats-officedocument.presentationml.presentation'
            : 'application/pdf';

        $headers = ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff'];

        return $inline
            ? Storage::disk('local')->response($path, $name, $headers)
            : Storage::disk('local')->download($path, $name, $headers);
    }

    public function isPublic(string $key): bool
    {
        return (bool) (self::CATALOG[$key]['public'] ?? false);
    }

    protected function size(int $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1, ',', '.').' MB'
            : max(1, (int) round($bytes / 1024)).' KB';
    }
}
