<?php

namespace App\Http\Middleware;

use App\Services\AnnouncementService;
use App\Services\PresenceService;
use App\Support\TenantModules;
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
                    'photo_url' => app(\App\Services\ProfilePhotoService::class)->urlForUser($user),
                    'photo_is_public' => app(\App\Services\ProfilePhotoService::class)->linkedProfessional($user) !== null,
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
                'modules' => TenantModules::states($tenant),
                'has_quotes' => fn () => ! $tenant->sellsProducts() && \App\Models\Service::query()->where('tenant_id', $tenant->id)->whereNotNull('quote_form')->exists(),
                'demo_page' => $tenant->isProspectDemo(),
                'demo' => $tenant->isProspectDemo() ? app(\App\Services\ProspectService::class)->demoProps($tenant) : null,
            ] : null,
            'inbox' => match (true) {
                $tenant && $user && $user->tenant_id === $tenant->id => fn () => app(AnnouncementService::class)->panelProps($user, $request->query('comunicado')),
                ! $tenant && $user && $user->isSeller() => fn () => app(AnnouncementService::class)->panelProps($user, $request->query('comunicado'), '/admin/avisos'),
                default => null,
            },
            'onlineNow' => ! $tenant && $user && $user->isAdmin() && $user->active
                ? fn () => app(PresenceService::class)->totals()
                : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'currentPath' => '/'.ltrim($request->path(), '/'),
        ]);
    }
}
