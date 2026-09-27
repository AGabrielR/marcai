<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(protected TenantContext $context) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $tenant = $this->context->current();
        $user = $request->user();

        return array_merge(parent::share($request), [
            'appName' => config('app.name'),
            'impersonating' => $request->session()->get('impersonator'),
            'reverb' => [
                'key' => config('broadcasting.client.key'),
                'host' => config('broadcasting.client.host'),
                'port' => config('broadcasting.client.port'),
                'scheme' => config('broadcasting.client.scheme'),
            ],
            'push' => [
                'enabled' => (bool) config('webpush.enabled'),
                'public_key' => config('webpush.public_key'),
            ],
            'sentry' => config('services.sentry_frontend.dsn') ? [
                'dsn' => config('services.sentry_frontend.dsn'),
                'environment' => config('services.sentry_frontend.environment'),
                'tenant' => $tenant?->slug,
            ] : null,
            'centralUrl' => config('app.url'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'tenant_id' => $user->tenant_id,
                    'is_seller' => $user->isSeller(),
                    'is_staff' => $user->isStaff(),
                    'professional_id' => $user->agendaProfessionalId(),
                    'partner_name' => $user->partner?->name,
                ] : null,
            ],
            'tenant' => $tenant ? [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'segment' => $tenant->segment,
                'phone' => $tenant->phone,
                'address' => $tenant->address,
                'primary_color' => $tenant->primary_color,
                'secondary_color' => $tenant->secondary_color,
                'logo_url' => $tenant->logo_url,
                'mode' => $tenant->mode->value,
                'sells_products' => $tenant->sellsProducts(),
                'labels' => $tenant->labels(),
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'currentPath' => '/'.ltrim($request->path(), '/'),
        ]);
    }
}
