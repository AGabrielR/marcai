<?php

namespace App\Services;

use App\Events\AppointmentReminder;
use App\Models\Appointment;
use App\Models\Tenant;
use Carbon\CarbonImmutable;

class ReminderService
{
    public function dispatchDue(?Tenant $only = null): int
    {
        $tenants = Tenant::query()
            ->active()
            ->when($only, fn ($query) => $query->whereKey($only->id))
            ->get();

        $sent = 0;

        foreach ($tenants as $tenant) {
            $sent += $this->dispatchForTenant($tenant);
        }

        return $sent;
    }

    public function dispatchForTenant(Tenant $tenant): int
    {
        $lead = max(1, (int) $tenant->reminder_minutes_before);
        $now = CarbonImmutable::now($tenant->timezone);
        $limit = $now->addMinutes($lead);

        $dates = array_unique([$now->toDateString(), $limit->toDateString()]);

        $appointments = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where(function ($query) use ($dates) {
                foreach ($dates as $date) {
                    $query->orWhereDate('scheduled_date', $date);
                }
            })
            ->blocking()
            ->notReminded()
            ->with(['service', 'location', 'tenant'])
            ->orderBy('start_time')
            ->get();

        $sent = 0;

        foreach ($appointments as $appointment) {
            $startsAt = $this->startsAt($appointment, $tenant);

            if ($startsAt->lessThan($now) || $startsAt->greaterThan($limit)) {
                continue;
            }

            AppointmentReminder::dispatch($appointment, (int) ceil($now->diffInMinutes($startsAt, false)));

            $appointment->update(['reminded_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    protected function startsAt(Appointment $appointment, Tenant $tenant): CarbonImmutable
    {
        return CarbonImmutable::parse(
            $appointment->scheduled_date->toDateString().' '.$appointment->start_time,
            $tenant->timezone
        );
    }
}
