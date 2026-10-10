<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

class CustomerDeviceService
{
    public const COOKIE = 'marcai_aparelho';

    public const LIFETIME_DAYS = 180;

    public const LINK_DAYS = 30;

    public const HISTORY_LIMIT = 10;

    public function getAll(Customer $customer): Collection
    {
        return $customer->devices()->orderByDesc('last_used_at')->get();
    }

    public function findOrFail(int $id): CustomerDevice
    {
        return CustomerDevice::query()->findOrFail($id);
    }

    public function create(array $data): CustomerDevice
    {
        return CustomerDevice::query()->create($data);
    }

    public function update(Model $device, array $data): CustomerDevice
    {
        $device->update($data);

        return $device;
    }

    public function delete(Model $device): void
    {
        $device->delete();
    }

    public function recognize(Tenant $tenant, ?string $token): ?CustomerDevice
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        $device = CustomerDevice::query()
            ->where('token_hash', $this->hash($token))
            ->where('expires_at', '>', now())
            ->first();

        if (! $device) {
            return null;
        }

        $customer = Customer::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->find($device->customer_id);

        if (! $customer) {
            return null;
        }

        $device->setRelation('customer', $customer);

        if ($device->last_used_at === null || $device->last_used_at->lt(now()->subHour())) {
            CustomerDevice::query()->whereKey($device->id)->update(['last_used_at' => now()]);
        }

        return $device;
    }

    public function rememberBooking(Tenant $tenant, Appointment $appointment, ?string $currentToken): ?Cookie
    {
        if (! $appointment->customer_id) {
            return null;
        }

        $owner = $this->holderId($appointment->customer_id);
        $current = $this->recognize($tenant, $currentToken);

        if ($current && $current->customer_id === $owner) {
            $current->forceFill(['expires_at' => now()->addDays(self::LIFETIME_DAYS), 'last_used_at' => now()])->save();
            $this->attach($appointment, $current);

            return $this->cookie($currentToken);
        }

        if ($current) {
            $current->delete();
        }

        [$device, $token] = $this->issue($owner, false);
        $this->attach($appointment, $device);

        return $this->cookie($token);
    }

    protected function holderId(int $customerId): int
    {
        return (int) (Customer::query()->withoutGlobalScope('tenant')->withTrashed()->whereKey($customerId)->value('guardian_id') ?? $customerId);
    }

    protected function familyIds(int $holderId): array
    {
        return Customer::query()
            ->withoutGlobalScope('tenant')
            ->withTrashed()
            ->where(fn ($query) => $query->whereKey($holderId)->orWhere('guardian_id', $holderId))
            ->pluck('id')
            ->all();
    }

    public function forget(Tenant $tenant, ?string $token): void
    {
        $this->recognize($tenant, $token)?->delete();
    }

    public function revokeFor(Customer $customer): int
    {
        return CustomerDevice::query()->where('customer_id', $customer->id)->delete();
    }

    public function purgeExpired(): int
    {
        $orphans = Customer::query()->withoutGlobalScope('tenant')->onlyTrashed()->select('id');

        return CustomerDevice::query()
            ->where(fn ($query) => $query
                ->where('expires_at', '<=', now())
                ->orWhereIn('customer_id', $orphans))
            ->delete();
    }

    public function cookie(string $token): Cookie
    {
        return cookie()->make(
            self::COOKIE,
            $token,
            self::LIFETIME_DAYS * 24 * 60,
            '/',
            null,
            true,
            true,
            false,
            'lax'
        );
    }

    public function forgetCookie(): Cookie
    {
        return cookie()->forget(self::COOKIE, '/', null);
    }

    public function linkFor(Appointment $appointment): ?string
    {
        if (! $appointment->customer_id) {
            return null;
        }

        $tenant = $appointment->tenant;
        $customer = Customer::query()->withoutGlobalScope('tenant')->find($this->holderId($appointment->customer_id));

        if (! $tenant || ! $customer) {
            return null;
        }

        $path = URL::temporarySignedRoute(
            'shortcut.link',
            now()->addDays(self::LINK_DAYS)->startOfDay(),
            ['customer' => $customer->id, 'v' => $customer->shortcut_link_version],
            false
        );

        return $tenant->url.$path;
    }

    public function claim(Tenant $tenant, int $customerId, int $version, ?string $currentToken): ?Cookie
    {
        return DB::transaction(function () use ($tenant, $customerId, $version, $currentToken) {
            $customer = Customer::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->lockForUpdate()
                ->find($customerId);

            if (! $customer || (int) $customer->shortcut_link_version !== $version) {
                return null;
            }

            $customer->forceFill(['shortcut_link_version' => $version + 1])->save();

            $this->recognize($tenant, $currentToken)?->delete();

            [, $token] = $this->issue($customer->id, true);

            return $this->cookie($token);
        });
    }

    public function welcome(Tenant $tenant, CustomerDevice $device): ?array
    {
        $history = $this->history($tenant, $device);

        if ($history->isEmpty()) {
            return null;
        }

        $last = $history->first();
        $shortcuts = [];

        $lastShortcut = $this->shortcut($tenant, $last, 'last');

        if ($lastShortcut) {
            $shortcuts[] = $lastShortcut;
        }

        $usual = $this->usual($tenant, $history);

        if ($usual && $this->key($tenant, $usual) !== $this->key($tenant, $last)) {
            $usualShortcut = $this->shortcut($tenant, $usual, 'usual');

            if ($usualShortcut) {
                $shortcuts[] = $usualShortcut;
            }
        }

        if ($shortcuts === []) {
            return null;
        }

        $name = $device->trusted
            ? $device->customer->firstName()
            : (strtok(trim((string) $last->customer_name), ' ') ?: '');

        return [
            'first_name' => $name,
            'shortcuts' => $shortcuts,
        ];
    }

    public function remembers(Tenant $tenant, ?string $token, Appointment $appointment): bool
    {
        $device = $this->recognize($tenant, $token);

        return $device !== null && $appointment->customer_device_id === $device->id;
    }

    protected function issue(int $customerId, bool $trusted): array
    {
        $token = Str::random(64);

        $device = CustomerDevice::query()->create([
            'customer_id' => $customerId,
            'token_hash' => $this->hash($token),
            'trusted' => $trusted,
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::LIFETIME_DAYS),
        ]);

        return [$device, $token];
    }

    protected function attach(Appointment $appointment, CustomerDevice $device): void
    {
        DB::table('appointments')->where('id', $appointment->id)->update(['customer_device_id' => $device->id]);
        $appointment->setAttribute('customer_device_id', $device->id);
    }

    protected function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    protected function history(Tenant $tenant, CustomerDevice $device): Collection
    {
        return Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereIn('customer_id', $this->familyIds($device->customer_id))
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->when(! $device->trusted, fn ($query) => $query->where('customer_device_id', $device->id))
            ->when(
                $tenant->sellsProducts(),
                fn ($query) => $query->whereHas('items'),
                fn ($query) => $query->whereDoesntHave('items')
            )
            ->with('items')
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get();
    }

    protected function usual(Tenant $tenant, Collection $history): ?Appointment
    {
        $counts = [];

        foreach ($history as $appointment) {
            $key = $this->key($tenant, $appointment);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $best = null;

        foreach ($history as $appointment) {
            $key = $this->key($tenant, $appointment);

            if ($counts[$key] < 2) {
                continue;
            }

            if ($best === null || $counts[$key] > $counts[$this->key($tenant, $best)]) {
                $best = $appointment;
            }
        }

        return $best;
    }

    protected function key(Tenant $tenant, Appointment $appointment): string
    {
        $location = $tenant->usesLocations() ? (int) $appointment->location_id : 0;

        if ($tenant->sellsProducts()) {
            $items = $appointment->items
                ->groupBy('service_id')
                ->map(fn ($lines) => $lines->sum('quantity'))
                ->sortKeys()
                ->map(fn ($quantity, $id) => $id.'x'.$quantity)
                ->implode(',');

            return 'l'.$location.'|'.$items;
        }

        $professional = $tenant->usesProfessionals() ? (int) $appointment->professional_id : 0;

        return 's'.$appointment->service_id.'|p'.$professional.'|l'.$location;
    }

    protected function shortcut(Tenant $tenant, Appointment $appointment, string $kind): ?array
    {
        $warnings = [];
        $location = $this->location($tenant, $appointment->location_id, $warnings);

        if ($tenant->sellsProducts()) {
            $items = [];

            foreach ($appointment->items->groupBy('service_id') as $serviceId => $lines) {
                $product = $this->activeService($tenant, (int) $serviceId);

                if (! $product) {
                    $warnings[] = $lines->first()->name.' não está mais disponível.';

                    continue;
                }

                $items[] = [
                    'id' => $product->id,
                    'name' => $product->name,
                    'price' => $product->price,
                    'quantity' => (int) $lines->sum(fn (AppointmentItem $line) => $line->quantity),
                ];
            }

            if ($items === []) {
                return null;
            }

            return [
                'kind' => $kind,
                'items' => $items,
                'location' => $location ? ['id' => $location->id, 'name' => $location->name] : null,
                'warnings' => $warnings,
            ];
        }

        $service = $this->activeService($tenant, (int) $appointment->service_id);

        if (! $service) {
            return null;
        }

        $professional = $this->professional($tenant, $appointment->professional_id, $service, $location, $warnings);

        return [
            'kind' => $kind,
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'price' => $service->price,
                'duration' => $service->slots * $tenant->slot_interval_minutes,
            ],
            'professional' => $professional ? ['id' => $professional->id, 'name' => $professional->name] : null,
            'location' => $location ? ['id' => $location->id, 'name' => $location->name] : null,
            'warnings' => $warnings,
        ];
    }

    protected function activeService(Tenant $tenant, int $id): ?Service
    {
        return Service::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->whereNull('quote_form')
            ->find($id);
    }

    protected function location(Tenant $tenant, ?int $id, array &$warnings): ?Location
    {
        if (! $id || ! $tenant->usesLocations()) {
            return null;
        }

        $location = Location::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->find($id);

        if (! $location) {
            $gone = Location::query()->withoutGlobalScope('tenant')->withTrashed()->where('tenant_id', $tenant->id)->find($id);
            $warnings[] = ($gone?->name ?? 'A unidade').' não está mais disponível.';
        }

        return $location;
    }

    protected function professional(Tenant $tenant, ?int $id, Service $service, ?Location $location, array &$warnings): ?Professional
    {
        if (! $id || ! $tenant->usesProfessionals()) {
            return null;
        }

        $professional = Professional::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->active()
            ->with(['services', 'locations'])
            ->find($id);

        if (! $professional) {
            $gone = Professional::query()->withoutGlobalScope('tenant')->withTrashed()->where('tenant_id', $tenant->id)->find($id);
            $warnings[] = ($gone?->name ?? 'O profissional').' não está mais disponível.';

            return null;
        }

        $serviceIds = $professional->services->pluck('id');

        if ($serviceIds->isNotEmpty() && ! $serviceIds->contains($service->id)) {
            $warnings[] = $professional->name.' não faz mais '.$service->name.'.';

            return null;
        }

        $locationIds = $professional->locations->pluck('id');

        if ($location && $locationIds->isNotEmpty() && ! $locationIds->contains($location->id)) {
            $warnings[] = $professional->name.' não atende mais em '.$location->name.'.';

            return null;
        }

        return $professional;
    }
}
