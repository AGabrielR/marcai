<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SeoService;
use App\Services\ServiceService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected ServiceService $services,
    ) {}

    public function index(Request $request): Response
    {
        if ($this->context->has()) {
            return app(\App\Http\Controllers\PublicSite\BookingController::class)->index($request)
                ->withViewData(app(SeoService::class)->tenant($this->context->currentOrFail(), $request->getSchemeAndHttpHost()));
        }

        $plans = \App\Models\Plan::active()->ordered()->get();
        $sales = Tenant::where('slug', config('app.sales_slug'))->where('active', true)->first();

        return Inertia::render('Central/Welcome', [
            'demoUrl' => $sales?->url,
            'contact' => [
                'name' => config('app.contact_name'),
                'phone' => config('app.contact_phone'),
                'phone_digits' => preg_replace('/\D+/', '', config('app.contact_phone')),
            ],
            'plans' => $plans->map(fn (\App\Models\Plan $plan) => [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'price' => (float) $plan->price,
                'annual_monthly' => \App\Enums\BillingCycle::Anual->monthlyFromPlan((float) $plan->price),
                'annual_total' => round((float) $plan->price * \App\Enums\BillingCycle::ANNUAL_MONTHS_PAID),
                'max_professionals' => $plan->max_professionals,
                'max_locations' => $plan->max_locations,
            ])->values(),
            'tenants' => Tenant::active()->where('is_demo', false)->orderBy('name')->get()->map(fn (Tenant $tenant) => [
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'segment' => $tenant->segment,
                'url' => $tenant->url,
                'primary_color' => $tenant->primary_color,
                'logo_url' => $tenant->logo_url,
            ]),
        ])->withViewData(app(SeoService::class)->landing($plans));
    }
}
