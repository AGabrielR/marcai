<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Professional;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ProfessionalService
{
    public function getAll(): Collection
    {
        return Professional::query()
            ->with('locations')
            ->withCount(['appointments as appointments_count'])
            ->ordered()
            ->get();
    }

    public function getActive(?int $locationId = null): Collection
    {
        return Professional::query()
            ->active()
            ->atLocation($locationId)
            ->with('locations')
            ->ordered()
            ->get();
    }

    public function findOrFail(int $id): Professional
    {
        return Professional::findOrFail($id);
    }

    public function create(array $data): Professional
    {
        $locationIds = $this->pullLocationIds($data);
        $data['slug'] = $this->uniqueSlug($data['name']);

        $professional = Professional::create($data);
        $professional->locations()->sync($this->allowedLocationIds($locationIds));

        return $professional->load('locations');
    }

    public function update(Professional $professional, array $data): Professional
    {
        $locationIds = $this->pullLocationIds($data);

        if (isset($data['name'])) {
            $data['slug'] = $this->uniqueSlug($data['name'], $professional->id);
        }

        $professional->update($data);

        if ($locationIds !== null) {
            $professional->locations()->sync($this->allowedLocationIds($locationIds));
        }

        return $professional->refresh()->load('locations');
    }

    public function delete(Professional $professional): void
    {
        $professional->delete();
    }

    public function toggleActive(Professional $professional): Professional
    {
        $professional->update(['active' => ! $professional->active]);

        return $professional->refresh();
    }

    public function createDefaults(Tenant $tenant, array $professionals): void
    {
        foreach ($professionals as $index => $professional) {
            $created = Professional::create([
                'tenant_id' => $tenant->id,
                'name' => $professional['name'],
                'slug' => Str::slug($professional['name']),
                'role' => $professional['role'] ?? null,
                'color' => $professional['color'] ?? '#0D9488',
                'active' => true,
                'sort_order' => $index,
            ]);

            $created->locations()->sync(array_filter((array) ($professional['location_ids'] ?? [])));
        }
    }

    protected function pullLocationIds(array &$data): ?array
    {
        if (! array_key_exists('location_ids', $data)) {
            return null;
        }

        $ids = $data['location_ids'];
        unset($data['location_ids']);

        return array_values(array_filter(array_map('intval', (array) $ids)));
    }

    protected function allowedLocationIds(?array $ids): array
    {
        if (blank($ids)) {
            return [];
        }

        return Location::query()
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();
    }

    protected function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value);
        $slug = $base;
        $counter = 2;

        while (Professional::where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->withTrashed()
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
