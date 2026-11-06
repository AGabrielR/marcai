<?php

namespace App\Services;

use App\Enums\AnyProfessionalRule;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Professional;
use App\Models\Service;
use App\Models\Tenant;

class ProfessionalAssigner
{
    public function __construct(protected AvailabilityService $availability) {}

    public function pick(
        Tenant $tenant,
        Service $service,
        string $date,
        string $time,
        ?Location $location = null,
        int $travelSlots = 0,
        ?int $prefer = null
    ): ?Professional {
        $free = $this->availability->freeProfessionals($tenant, $service, $date, $time, $location, $travelSlots);

        if ($free->isEmpty()) {
            return null;
        }

        if ($prefer !== null && ($kept = $free->firstWhere('id', $prefer))) {
            return $kept;
        }

        return match ($tenant->anyProfessionalRule()) {
            AnyProfessionalRule::OrdemDeExibicao => $free->first(),
            AnyProfessionalRule::MenosNoDia => $this->leastBusy($tenant, $date, $free),
            AnyProfessionalRule::Revezamento => $this->nextInTurn($tenant, $service, $location, $free),
        };
    }

    protected function leastBusy(Tenant $tenant, string $date, $free): Professional
    {
        $counts = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereDate('scheduled_date', $date)
            ->whereIn('professional_id', $free->pluck('id'))
            ->where('status', '!=', AppointmentStatus::Cancelado->value)
            ->selectRaw('professional_id, count(*) as total')
            ->groupBy('professional_id')
            ->pluck('total', 'professional_id');

        return $free->sortBy(fn (Professional $professional) => (int) ($counts[$professional->id] ?? 0))->first();
    }

    protected function nextInTurn(Tenant $tenant, Service $service, ?Location $location, $free): Professional
    {
        $last = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('auto_assigned', true)
            ->latest('id')
            ->value('professional_id');

        $team = $this->availability->eligibleProfessionals($tenant, $service, $location)->values();
        $position = $team->search(fn (Professional $professional) => $professional->id === $last);

        if ($position === false) {
            return $free->first();
        }

        $order = $team->slice($position + 1)->concat($team->slice(0, $position + 1));

        return $order->first(fn (Professional $professional) => $free->contains('id', $professional->id)) ?? $free->first();
    }
}
