<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\ScheduleBlock;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class ScheduleBlockService
{
    public function __construct(protected AvailabilityService $availability) {}

    public function getAll(): Collection
    {
        return ScheduleBlock::query()
            ->with(['location', 'professional'])
            ->orderByDesc('starts_on')
            ->get();
    }

    public function findOrFail(int $id): ScheduleBlock
    {
        return ScheduleBlock::findOrFail($id);
    }

    public function create(array $data): ScheduleBlock
    {
        $block = ScheduleBlock::create($this->normalize($data));

        $this->availability->bumpVersion($block->tenant);

        return $block->load(['location', 'professional']);
    }

    public function update(ScheduleBlock $block, array $data): ScheduleBlock
    {
        $block->update($this->normalize($data));

        $this->availability->bumpVersion($block->tenant);

        return $block->refresh()->load(['location', 'professional']);
    }

    public function delete(ScheduleBlock $block): void
    {
        $tenant = $block->tenant;

        $block->delete();

        $this->availability->bumpVersion($tenant);
    }

    /**
     * Agendamentos que caem dentro do período fechado e ainda ocupam horário.
     */
    public function conflicts(Tenant $tenant, array $data): Collection
    {
        $data = $this->normalize($data);

        $query = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->blocking()
            ->whereDate('scheduled_date', '>=', $data['starts_on'])
            ->whereDate('scheduled_date', '<=', $data['ends_on'])
            ->with(['service', 'location', 'professional'])
            ->orderBy('scheduled_date')
            ->orderBy('start_time');

        if ($data['location_id'] !== null) {
            $query->where('location_id', $data['location_id']);
        }

        if ($data['professional_id'] !== null) {
            $query->where('professional_id', $data['professional_id']);
        }

        if ($data['starts_at'] !== null || $data['ends_at'] !== null) {
            $from = $data['starts_at'] ?? '00:00:00';
            $to = $data['ends_at'] ?? '23:59:59';

            $query->where('start_time', '<', $to)->where('end_time', '>', $from);
        }

        return $query->get();
    }

    public function conflictsFor(ScheduleBlock $block): Collection
    {
        return $this->conflicts($block->tenant, [
            'location_id' => $block->location_id,
            'professional_id' => $block->professional_id,
            'starts_on' => $block->starts_on->toDateString(),
            'ends_on' => $block->ends_on->toDateString(),
            'starts_at' => $block->starts_at,
            'ends_at' => $block->ends_at,
        ]);
    }

    public function summary(Tenant $tenant): array
    {
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $blocks = ScheduleBlock::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->upcoming($today)
            ->get();

        return [
            'upcoming' => $blocks->count(),
            'pending_conflicts' => $blocks->sum(fn (ScheduleBlock $block) => $this->conflictsFor($block)->count()),
        ];
    }

    public function accessPause(\App\Models\User $user): ?ScheduleBlock
    {
        if (! $user->isStaff() || ! $user->professional_id || ! $user->tenant_id) {
            return null;
        }

        $tenant = Tenant::query()->find($user->tenant_id);

        if (! $tenant) {
            return null;
        }

        $today = \Carbon\CarbonImmutable::now($tenant->timezone)->toDateString();

        return ScheduleBlock::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('professional_id', $user->professional_id)
            ->where('pauses_access', true)
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->orderByDesc('ends_on')
            ->first();
    }

    public static function pauseMessage(ScheduleBlock $block): string
    {
        return 'Seu acesso ao painel está pausado durante as férias, até '.$block->ends_on->format('d/m').'. Ele volta sozinho no dia '.$block->ends_on->addDay()->format('d/m').'.';
    }

    protected function normalize(array $data): array
    {
        $allDay = (bool) ($data['all_day'] ?? true);

        $startsOn = $data['starts_on'];
        $endsOn = ($data['ends_on'] ?? null) ?: $startsOn;

        if ($endsOn < $startsOn) {
            [$startsOn, $endsOn] = [$endsOn, $startsOn];
        }

        return [
            'location_id' => ($data['location_id'] ?? null) ?: null,
            'professional_id' => ($data['professional_id'] ?? null) ?: null,
            'pauses_access' => $allDay && ! empty($data['professional_id']) && filter_var($data['pauses_access'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'reason' => ($data['reason'] ?? null) ?: null,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'starts_at' => $allDay ? null : $this->time($data['starts_at'] ?? null),
            'ends_at' => $allDay ? null : $this->time($data['ends_at'] ?? null),
        ];
    }

    protected function time(?string $value): ?string
    {
        return $value ? substr($value, 0, 5).':00' : null;
    }
}
