<?php

namespace App\Http\Controllers;

use App\Services\SeoService;
use App\Support\TenantContext;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function __construct(protected SeoService $seo) {}

    public function robots(TenantContext $context): Response
    {
        return response($this->seo->robots($context->current()), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function sitemap(): Response
    {
        return response($this->seo->sitemap(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
