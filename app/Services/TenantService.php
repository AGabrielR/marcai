<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Support\WhatsAppMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TenantService
{
    public function __construct(
        protected AvailabilityService $availability,
        protected BusinessHourService $businessHours,
    ) {}

    public function getAll(?string $search = null, ?string $status = null): Collection
    {
        return Tenant::query()
            ->whereNull('demo_expires_on')
            ->withCount([
                'appointments as appointments_count',
                'services as services_count',
            ])
            ->when($search, function ($query, $search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($status === 'ativos', fn ($query) => $query->where('active', true))
            ->when($status === 'inativos', fn ($query) => $query->where('active', false))
            ->orderBy('name')
            ->get();
    }

    public function findOrFail(int $id): Tenant
    {
        return Tenant::withCount(['appointments as appointments_count'])->findOrFail($id);
    }

    public function create(array $data): Tenant
    {
        return DB::transaction(function () use ($data) {
            $tenant = Tenant::create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['slug'] ?? $data['name']),
                'segment' => $data['segment'] ?? null,
                'mode' => $data['mode'] ?? \App\Enums\TenantMode::Servicos->value,
                'delivery_enabled' => $data['delivery_enabled'] ?? false,
                'delivery_fee' => $data['delivery_fee'] ?? null,
                'orders_per_window' => $data['orders_per_window'] ?? 6,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'active' => $data['active'] ?? true,
                'is_demo' => $data['is_demo'] ?? false,
                'referred_by_id' => $data['referred_by_id'] ?? null,
                'primary_color' => $data['primary_color'] ?? '#0D9488',
                'secondary_color' => $data['secondary_color'] ?? '#18181B',
                'timezone' => $data['timezone'] ?? 'America/Sao_Paulo',
                'slot_interval_minutes' => $data['slot_interval_minutes'] ?? 30,
                'min_notice_minutes' => $data['min_notice_minutes'] ?? 60,
                'max_advance_days' => $data['max_advance_days'] ?? 30,
                'reminder_minutes_before' => $data['reminder_minutes_before'] ?? 20,
                'locations_enabled' => $data['locations_enabled'] ?? false,
                'professionals_enabled' => $data['professionals_enabled'] ?? false,
                'reviews_enabled' => $data['reviews_enabled'] ?? true,
                'payment_alerts_enabled' => $data['payment_alerts_enabled'] ?? true,
                'payment_alert_hours' => $data['payment_alert_hours'] ?? 24,
                'whatsapp_template' => $data['whatsapp_template'] ?? null,
            ]);

            if (! empty($data['owner_name'])) {
                User::create([
                    'tenant_id' => $tenant->id,
                    'name' => $data['owner_name'],
                    'email' => $data['owner_email'] ?? null,
                    'phone' => $data['owner_phone'] ?? null,
                    'password' => $data['owner_password'],
                    'role' => UserRole::Cliente,
                    'active' => true,
                ]);
            }

            $this->businessHours->createDefaults($tenant);

            return $tenant;
        });
    }

    public function update(Tenant $tenant, array $data): Tenant
    {
        if (isset($data['slug'])) {
            $data['slug'] = $this->uniqueSlug($data['slug'], $tenant->id);
        }

        if (array_key_exists('whatsapp_template', $data) && WhatsAppMessage::isDefault($data['whatsapp_template'])) {
            $data['whatsapp_template'] = null;
        }

        if (array_key_exists('whatsapp_templates', $data)) {
            $data['whatsapp_templates'] = \App\Support\WhatsAppTemplates::normalize($tenant, array_merge($tenant->whatsapp_templates ?? [], (array) $data['whatsapp_templates']));
        }

        $tenant->update($data);
        $this->availability->bumpVersion($tenant);

        return $tenant->refresh();
    }

    public function openNextMonth(Tenant $tenant): ?string
    {
        $release = \App\Support\BookingRelease::for($tenant);

        if ($release->closedMonth === null) {
            return null;
        }

        $tenant->update(['released_month' => $release->closedMonth->toDateString()]);
        $this->availability->bumpVersion($tenant);

        return $release->closedMonthName();
    }

    public function updateModules(Tenant $tenant, array $modules): Tenant
    {
        $disabled = collect(\App\Support\TenantModules::keys())
            ->reject(fn (string $key) => $key === 'reviews')
            ->filter(fn (string $key) => ! ($modules[$key] ?? true))
            ->values()
            ->all();

        $tenant->forceFill([
            'disabled_modules' => $disabled === [] ? null : $disabled,
            'reviews_enabled' => (bool) ($modules['reviews'] ?? $tenant->reviews_enabled),
        ])->save();

        return $tenant->refresh();
    }

    public function updateAppearance(Tenant $tenant, array $data, $logo = null, bool $removeLogo = false): Tenant
    {
        if ($removeLogo && $tenant->logo_path) {
            Storage::disk('public')->delete($tenant->logo_path);
            $data['logo_path'] = null;
        }

        if ($logo) {
            if ($tenant->logo_path) {
                Storage::disk('public')->delete($tenant->logo_path);
            }

            $data['logo_path'] = $logo->store('tenants', 'public');
        }

        $tenant->update($data);

        return $tenant->refresh();
    }

    public function syncOwner(Tenant $tenant, array $data): void
    {
        $owner = $tenant->users()->where('role', UserRole::Cliente->value)->orderBy('id')->first();

        if (! $owner) {
            if (empty($data['owner_email']) && empty($data['owner_phone'])) {
                return;
            }

            User::create([
                'tenant_id' => $tenant->id,
                'name' => $data['owner_name'] ?? $tenant->name,
                'email' => $data['owner_email'] ?? null,
                'phone' => $data['owner_phone'] ?? null,
                'password' => $data['owner_password'] ?? Str::password(12),
                'role' => UserRole::Cliente,
                'active' => true,
            ]);

            return;
        }

        $payload = [];

        if (! empty($data['owner_name'])) {
            $payload['name'] = $data['owner_name'];
        }

        if (! empty($data['owner_email'])) {
            $payload['email'] = $data['owner_email'];
        }

        if (! empty($data['owner_phone'])) {
            $payload['phone'] = $data['owner_phone'];
        }

        if (! empty($data['owner_password'])) {
            $payload['password'] = $data['owner_password'];
        }

        if ($payload !== []) {
            $owner->update($payload);
        }
    }

    public function toggleActive(Tenant $tenant): Tenant
    {
        $tenant->update(['active' => ! $tenant->active]);
        $this->availability->bumpVersion($tenant);

        return $tenant->refresh();
    }

    public function delete(Tenant $tenant): void
    {
        $this->availability->bumpVersion($tenant);
        $tenant->delete();
    }

    public function metrics(): array
    {
        return [
            'tenants' => Tenant::whereNull('demo_expires_on')->count(),
            'active' => Tenant::whereNull('demo_expires_on')->where('active', true)->count(),
            'inactive' => Tenant::whereNull('demo_expires_on')->where('active', false)->count(),
            'appointments_today' => DB::table('appointments')
                ->whereNull('deleted_at')
                ->whereDate('scheduled_date', now()->toDateString())
                ->count(),
        ];
    }

    protected function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);
        $slug = $base;
        $counter = 2;

        while (Tenant::where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->withTrashed()
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
