<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class LocationService
{
    public function getAll(): Collection
    {
        return Location::query()
            ->withCount(['appointments as appointments_count'])
            ->ordered()
            ->get();
    }

    public function getActive(): Collection
    {
        return Location::query()->active()->ordered()->get();
    }

    public function findOrFail(int $id): Location
    {
        return Location::findOrFail($id);
    }

    public function create(array $data): Location
    {
        $data['slug'] = $this->uniqueSlug($data['name']);

        return Location::create($data);
    }

    public function update(Location $location, array $data): Location
    {
        if (isset($data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $location->id);
        }

        $location->update($data);

        return $location->refresh();
    }

    public function delete(Location $location): void
    {
        $location->delete();
    }

    public function toggleActive(Location $location): Location
    {
        $location->update(['active' => ! $location->active]);

        return $location->refresh();
    }

    public function createDefaults(Tenant $tenant, array $locations): void
    {
        foreach ($locations as $index => $location) {
            Location::create([
                'tenant_id' => $tenant->id,
                'name' => $location['name'],
                'slug' => Str::slug($location['name']),
                'address' => $location['address'] ?? null,
                'reference' => $location['reference'] ?? null,
                'active' => true,
                'sort_order' => $index,
            ]);
        }
    }

    protected function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);
        $slug = $base;
        $counter = 2;

        while (Location::where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->withTrashed()
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
