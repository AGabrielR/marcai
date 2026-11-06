<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class SeoService
{
    public const LANDING_TITLE = 'Agenda online e pedidos para o seu negócio';

    public const LANDING_DESCRIPTION = 'Sistema de agendamento online para barbearia, salão, manicure, arena, estúdio e quem vende por encomenda: o cliente marca ou pede pelo celular, sem baixar aplicativo, e você acompanha tudo num painel só. Primeiro mês grátis.';

    public function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public function landing(Collection $plans): array
    {
        $prices = $plans->pluck('price')->map(fn ($price) => (float) $price)->filter(fn (float $price) => $price > 0);

        $software = [
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => 'Marcaí',
            'url' => $this->base(),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web, Android, iOS',
            'inLanguage' => 'pt-BR',
            'description' => self::LANDING_DESCRIPTION,
            'image' => $this->base().'/brand/marcai-mark-512.png',
        ];

        if ($prices->isNotEmpty()) {
            $software['offers'] = [
                '@type' => 'AggregateOffer',
                'priceCurrency' => 'BRL',
                'lowPrice' => number_format($prices->min(), 2, '.', ''),
                'highPrice' => number_format($prices->max(), 2, '.', ''),
                'offerCount' => $prices->count(),
            ];
        }

        return $this->page(self::LANDING_TITLE.' · Marcaí', self::LANDING_DESCRIPTION, $this->base(), [
            $software,
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => 'Marcaí',
                'url' => $this->base(),
                'logo' => $this->base().'/brand/marcai-mark-512.png',
            ],
        ]);
    }

    public function central(string $title, string $description, string $path, bool $indexable = true): array
    {
        return $this->page($title.' · Marcaí', $description, $this->base().$path, [], $indexable);
    }

    public function tenant(Tenant $tenant, string $url): array
    {
        $business = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $tenant->name,
            'url' => $url,
            'description' => $tenant->segment,
            'telephone' => $tenant->phone,
            'address' => $tenant->address,
            'image' => $tenant->logo_url,
        ]);

        $action = $tenant->sellsProducts() ? 'Fazer pedido em ' : 'Agendar horário em ';

        return [
            'indexable' => $this->tenantIndexable($tenant),
            'pageTitle' => $action.$tenant->name,
            'canonical' => $url,
            'structuredData' => [$business],
        ];
    }

    public function tenantIndexable(Tenant $tenant): bool
    {
        return $tenant->active && ! $tenant->is_demo;
    }

    public function robots(?Tenant $tenant): string
    {
        if ($tenant !== null && ! $this->tenantIndexable($tenant)) {
            return "User-agent: *\nDisallow: /\n";
        }

        return implode("\n", [
            'User-agent: *',
            'Disallow: /painel',
            'Disallow: /admin',
            '',
            'Sitemap: '.$this->base().'/sitemap.xml',
            '',
        ]);
    }

    public function sitemap(): string
    {
        $urls = collect([
            ['loc' => $this->base().'/', 'priority' => '1.0'],
            ['loc' => $this->base().'/pagina-gratis', 'priority' => '0.8'],
            ['loc' => $this->base().'/guia/servicos', 'priority' => '0.7'],
            ['loc' => $this->base().'/guia/pedidos', 'priority' => '0.7'],
            ['loc' => $this->base().'/termos', 'priority' => '0.2'],
            ['loc' => $this->base().'/privacidade', 'priority' => '0.2'],
        ])->concat(
            Tenant::active()->where('is_demo', false)->orderBy('id')->get()
                ->map(fn (Tenant $tenant) => ['loc' => $tenant->url.'/', 'priority' => '0.6', 'lastmod' => $tenant->updated_at?->toDateString()])
        );

        $entries = $urls->map(fn (array $url) => '  <url><loc>'.e($url['loc']).'</loc>'
            .(! empty($url['lastmod']) ? '<lastmod>'.$url['lastmod'].'</lastmod>' : '')
            .'<priority>'.$url['priority'].'</priority></url>')->implode("\n");

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .$entries."\n"
            .'</urlset>'."\n";
    }

    protected function page(string $title, string $description, string $url, array $structuredData, bool $indexable = true): array
    {
        return [
            'indexable' => $indexable,
            'pageTitle' => $title,
            'canonical' => $url,
            'structuredData' => $structuredData,
            'shareMeta' => [
                'title' => $title,
                'description' => $description,
                'image' => $this->base().'/brand/marcai-mark-512.png',
                'url' => $url,
            ],
        ];
    }
}
