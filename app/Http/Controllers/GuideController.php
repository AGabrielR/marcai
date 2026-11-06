<?php

namespace App\Http\Controllers;

use App\Services\SeoService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GuideController extends Controller
{
    public const MODES = [
        'servicos' => [
            'title' => 'Guia do Marcaí para agendamentos',
            'description' => 'Como funciona o Marcaí para quem atende com hora marcada: a página de agendamento, a agenda do dia, clientes, assinaturas, equipe e configurações.',
        ],
        'pedidos' => [
            'title' => 'Guia do Marcaí para pedidos e encomendas',
            'description' => 'Como funciona o Marcaí para quem vende sob encomenda: o catálogo com carrinho, retirada e entrega, os pedidos do dia, clientes, assinaturas e configurações.',
        ],
    ];

    public function index(): RedirectResponse
    {
        return redirect('/guia/servicos');
    }

    public function show(string $mode): Response
    {
        $meta = self::MODES[$mode];

        return Inertia::render('Central/Guide', ['mode' => $mode])
            ->withViewData(app(SeoService::class)->central($meta['title'], $meta['description'], "/guia/{$mode}"));
    }
}
