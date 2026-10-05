<?php

namespace App\Services;

use App\Events\PaymentPending;
use App\Models\Appointment;
use App\Models\Tenant;

class PaymentAlertService
{
    public function __construct(protected PaymentService $payments) {}

    public function dispatchDue(?Tenant $only = null): int
    {
        $tenants = Tenant::query()
            ->where('active', true)
            ->where('payment_alerts_enabled', true)
            ->when($only, fn ($query) => $query->whereKey($only->id))
            ->get();

        $sent = 0;

        foreach ($tenants as $tenant) {
            if (! $tenant->usesModule('payments')) {
                continue;
            }

            $pending = $this->payments->pending($tenant, (int) $tenant->payment_alert_hours);

            if ($pending->isEmpty()) {
                continue;
            }

            PaymentPending::dispatch(
                $tenant,
                $pending->count(),
                round((float) $pending->sum(fn (Appointment $appointment) => $appointment->amountToCharge()), 2),
                $pending->take(3)->map(fn (Appointment $appointment) => [
                    'id' => $appointment->id,
                    'customer_name' => $appointment->customer_name,
                    'price' => $appointment->amountToCharge(),
                    'scheduled_date' => $appointment->scheduled_date->format('d/m/Y'),
                ])->values()->all()
            );

            $sent++;
        }

        return $sent;
    }
}
