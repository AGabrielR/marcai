<?php

namespace App\Services;

use App\Models\ServiceArea;
use App\Models\Tenant;
use Illuminate\Support\Collection;

class ServiceAreaService
{
    public function __construct(protected AvailabilityService $availability) {}

    public function getAll(): Collection
    {
        return ServiceArea::query()->orderBy('sort_order')->orderBy('name')->get();
    }

    public function findOrFail(int $id): ServiceArea
    {
        return ServiceArea::query()->findOrFail($id);
    }

    public function create(array $data): ServiceArea
    {
        $area = ServiceArea::create($this->clean($data) + [
            'sort_order' => (int) ServiceArea::query()->max('sort_order') + 1,
        ]);

        $this->bump($area);

        return $area;
    }

    public function update(ServiceArea $area, array $data): ServiceArea
    {
        $area->update($this->clean($data));
        $this->bump($area);

        return $area->refresh();
    }

    public function delete(ServiceArea $area): void
    {
        $area->delete();
        $this->bump($area);
    }

    public function setEnabled(Tenant $tenant, bool $enabled): Tenant
    {
        $tenant->update(['home_service_enabled' => $enabled]);
        $this->availability->bumpVersion($tenant);

        return $tenant->refresh();
    }

    public function format(ServiceArea $area, int $interval): array
    {
        return [
            'id' => $area->id,
            'name' => $area->name,
            'travel_minutes' => $area->travel_minutes,
            'reserved_minutes' => $area->travelSlots($interval) * max(5, $interval),
            'fee' => $area->fee === null ? null : (float) $area->fee,
            'active' => $area->active,
        ];
    }

    protected function clean(array $data): array
    {
        return [
            'name' => trim((string) $data['name']),
            'travel_minutes' => (int) $data['travel_minutes'],
            'fee' => isset($data['fee']) && (float) $data['fee'] > 0 ? round((float) $data['fee'], 2) : null,
            'active' => (bool) ($data['active'] ?? true),
        ];
    }

    protected function bump(ServiceArea $area): void
    {
        if ($area->tenant) {
            $this->availability->bumpVersion($area->tenant);
        }
    }
}
