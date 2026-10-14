<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ServiceService
{
    public function __construct(protected AvailabilityService $availability) {}

    public function getAll(): Collection
    {
        return Service::query()
            ->withCount(['appointments as appointments_count'])
            ->ordered()
            ->get();
    }

    public function getActive(): Collection
    {
        return Service::query()->active()->ordered()->get();
    }

    public function findOrFail(int $id): Service
    {
        return Service::findOrFail($id);
    }

    public function create(array $data, $image = null): Service
    {
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data = $this->normalizeSlots($data);
        unset($data['image'], $data['remove_image']);

        if ($image) {
            $data['image_path'] = $image->store('services', 'public');
        }

        $service = Service::create($data);
        $this->availability->bumpVersion($service->tenant);

        return $service;
    }

    public function update(Service $service, array $data, $image = null, bool $removeImage = false): Service
    {
        if (isset($data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $service->id);
        }

        $data = $this->normalizeSlots($data);
        unset($data['image'], $data['remove_image']);

        if ($removeImage && $service->image_path) {
            $this->deleteImage($service->image_path);
            $data['image_path'] = null;
        }

        if ($image) {
            if ($service->image_path) {
                $this->deleteImage($service->image_path);
            }

            $data['image_path'] = $image->store('services', 'public');
        }

        $service->update($data);
        $this->availability->bumpVersion($service->tenant);

        return $service->refresh();
    }

    public function delete(Service $service): void
    {
        $tenant = $service->tenant;

        if ($service->image_path) {
            $this->deleteImage($service->image_path);
        }

        $service->delete();
        $this->availability->bumpVersion($tenant);
    }

    protected function deleteImage(string $path): void
    {
        if (! \App\Support\DemoTemplates::isShared($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function toggleActive(Service $service): Service
    {
        $service->update(['active' => ! $service->active]);
        $this->availability->bumpVersion($service->tenant);

        return $service->refresh();
    }

    public function createDefaults(Tenant $tenant, array $services): void
    {
        foreach ($services as $index => $service) {
            Service::create([
                'tenant_id' => $tenant->id,
                'name' => $service['name'],
                'slug' => Str::slug($service['name']),
                'description' => $service['description'] ?? null,
                'price' => $service['price'] ?? null,
                'slots' => $service['slots'] ?? 1,
                'color' => $service['color'] ?? '#0D9488',
                'active' => true,
                'sort_order' => $index,
            ]);
        }

        $this->availability->bumpVersion($tenant);
    }

    protected function normalizeSlots(array $data): array
    {
        $tenant = app(\App\Support\TenantContext::class)->current();

        if ($tenant && $tenant->sellsProducts()) {
            $data['slots'] = 1;

            if (! empty($data['quote_form']) && ! \App\Enums\QuoteForm::from((int) $data['quote_form'])->forOrders()) {
                $data['quote_form'] = null;
            }
        }

        if (array_key_exists('place', $data) || array_key_exists('quote_form', $data)) {
            $data['place'] = ($tenant && $tenant->sellsProducts()) || ! empty($data['quote_form']) || empty($data['place'])
                ? \App\Enums\ServicePlace::NoLocal->value
                : (int) $data['place'];
        }

        if (array_key_exists('capacity', $data)) {
            $capacity = (int) $data['capacity'];
            $individual = ($tenant && $tenant->sellsProducts())
                || ! empty($data['quote_form'])
                || (int) ($data['place'] ?? \App\Enums\ServicePlace::NoLocal->value) !== \App\Enums\ServicePlace::NoLocal->value;
            $data['capacity'] = $individual || $capacity < 2 ? null : $capacity;
        }

        return $data;
    }

    protected function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);
        $slug = $base;
        $counter = 2;

        while (Service::where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->withTrashed()
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
