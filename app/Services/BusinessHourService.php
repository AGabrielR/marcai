<?php

namespace App\Services;

use App\Enums\Weekday;
use App\Models\BusinessHour;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BusinessHourService
{
    public function __construct(protected AvailabilityService $availability) {}

    public function getAll(): Collection
    {
        return BusinessHour::query()->orderBy('weekday')->orderBy('opens_at')->get();
    }

    public function findOrFail(int $id): BusinessHour
    {
        return BusinessHour::findOrFail($id);
    }

    public function groupedByWeekday(Tenant $tenant): array
    {
        $hours = BusinessHour::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('weekday')
            ->orderBy('opens_at')
            ->get()
            ->groupBy(fn (BusinessHour $hour) => $hour->weekday->value);

        return array_map(function (Weekday $weekday) use ($hours) {
            $rows = $hours->get($weekday->value, new Collection());

            return [
                'weekday' => $weekday->value,
                'label' => $weekday->label(),
                'short_label' => $weekday->shortLabel(),
                'active' => $rows->contains(fn (BusinessHour $hour) => $hour->active),
                'ranges' => $rows->map(fn (BusinessHour $hour) => [
                    'id' => $hour->id,
                    'opens_at' => substr($hour->opens_at, 0, 5),
                    'closes_at' => substr($hour->closes_at, 0, 5),
                ])->values()->all(),
            ];
        }, Weekday::cases());
    }

    public function create(array $data): BusinessHour
    {
        $hour = BusinessHour::create($data);
        $this->availability->bumpVersion($hour->tenant);

        return $hour;
    }

    public function update(BusinessHour $businessHour, array $data): BusinessHour
    {
        $businessHour->update($data);
        $this->availability->bumpVersion($businessHour->tenant);

        return $businessHour->refresh();
    }

    public function delete(BusinessHour $businessHour): void
    {
        $tenant = $businessHour->tenant;
        $businessHour->forceDelete();
        $this->availability->bumpVersion($tenant);
    }

    public function sync(Tenant $tenant, array $days): void
    {
        DB::transaction(function () use ($tenant, $days) {
            BusinessHour::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->forceDelete();

            foreach ($days as $day) {
                if (empty($day['active'])) {
                    continue;
                }

                foreach ($day['ranges'] ?? [] as $range) {
                    if (empty($range['opens_at']) || empty($range['closes_at'])) {
                        continue;
                    }

                    BusinessHour::create([
                        'tenant_id' => $tenant->id,
                        'weekday' => (int) $day['weekday'],
                        'opens_at' => $range['opens_at'].':00',
                        'closes_at' => $range['closes_at'].':00',
                        'active' => true,
                    ]);
                }
            }
        });

        $this->availability->bumpVersion($tenant);
    }

    public function createDefaults(Tenant $tenant): void
    {
        foreach ([1, 2, 3, 4, 5] as $weekday) {
            BusinessHour::create([
                'tenant_id' => $tenant->id,
                'weekday' => $weekday,
                'opens_at' => '09:00:00',
                'closes_at' => '12:00:00',
                'active' => true,
            ]);

            BusinessHour::create([
                'tenant_id' => $tenant->id,
                'weekday' => $weekday,
                'opens_at' => '13:00:00',
                'closes_at' => '18:00:00',
                'active' => true,
            ]);
        }

        BusinessHour::create([
            'tenant_id' => $tenant->id,
            'weekday' => 6,
            'opens_at' => '09:00:00',
            'closes_at' => '13:00:00',
            'active' => true,
        ]);

        $this->availability->bumpVersion($tenant);
    }
}
