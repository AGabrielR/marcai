<?php

namespace App\Http\Controllers;

use App\Support\BrazilianDate;
use Carbon\CarbonImmutable;
use Throwable;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function terms(): Response
    {
        return Inertia::render('Legal/Terms', $this->shared());
    }

    public function privacy(): Response
    {
        return Inertia::render('Legal/Privacy', $this->shared());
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
                'error_monitoring' => filled(config('sentry.dsn')) || filled(config('services.sentry_frontend.dsn')),
            ],
        ];
    }
}
