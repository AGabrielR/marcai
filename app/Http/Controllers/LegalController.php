<?php

namespace App\Http\Controllers;

use App\Services\SeoService;
use App\Support\BrazilianDate;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Throwable;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function terms(): Response
    {
        return Inertia::render('Legal/Terms', $this->shared())
            ->withViewData($this->seo('Termos de uso', 'Termos de uso do Marcaí, sistema de agendamento online e pedidos para pequenos negócios.', '/termos'));
    }

    public function privacy(): Response
    {
        return Inertia::render('Legal/Privacy', $this->shared())
            ->withViewData($this->seo('Política de privacidade', 'Como o Marcaí trata os dados de quem agenda e de quem usa o sistema, conforme a LGPD.', '/privacidade'));
    }

    protected function seo(string $title, string $description, string $path): array
    {
        return app(SeoService::class)->central($title, $description, $path, ! app(TenantContext::class)->has());
    }

    protected function updatedAt(): ?string
    {
        try {
            return BrazilianDate::date(CarbonImmutable::parse(config('app.legal.updated_at')));
        } catch (Throwable) {
            return null;
        }
    }

    protected function shared(): array
    {
        return [
            'legal' => [
                'entity' => config('app.legal.entity') ?: config('app.contact_name'),
                'document' => config('app.legal.document'),
                'email' => config('app.legal.email'),
                'city' => config('app.legal.city'),
                'phone' => config('app.contact_phone'),
                'updated_at' => $this->updatedAt(),
            ],
        ];
    }
}
