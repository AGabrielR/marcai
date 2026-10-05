<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function confirm(Appointment $appointment, ?PaymentMethod $method = null, ?string $paidAt = null): Appointment
    {
        $appointment->update([
            'paid_at' => $paidAt ? CarbonImmutable::parse($paidAt) : now(),
            'payment_method' => $method,
        ]);

        return $appointment->refresh();
    }

    public function undo(Appointment $appointment): Appointment
    {
        $appointment->update([
            'paid_at' => null,
            'payment_method' => null,
        ]);

        return $appointment->refresh();
    }

    public function markCharged(Appointment $appointment): Appointment
    {
        $appointment->update(['charged_at' => now()]);

        return $appointment->refresh();
    }

    /**
     * Entregue/atendido, ainda sem pagamento confirmado.
     */
    public function pending(Tenant $tenant, ?int $olderThanHours = null): Collection
    {
        $query = Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('status', AppointmentStatus::Concluido)
            ->whereNull('paid_at')
            ->whereRaw(Appointment::CHARGE_SQL.' > 0')
            ->with(['service', 'location', 'professional', 'items'])
            ->orderBy('scheduled_date')
            ->orderBy('start_time');

        if ($olderThanHours !== null) {
            $query->where('updated_at', '<=', now()->subHours($olderThanHours));
        }

        return $query->get();
    }

    public function summary(Tenant $tenant): array
    {
        $pending = $this->pending($tenant);
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        return [
            'count' => $pending->count(),
            'total' => round((float) $pending->sum(fn (Appointment $item) => $item->amountToCharge()), 2),
            'oldest_date' => $pending->first()?->scheduled_date?->toDateString(),
            'overdue' => $pending
                ->filter(fn (Appointment $item) => $item->scheduled_date->toDateString() < $today)
                ->count(),
        ];
    }

    public function receivedBetween(Tenant $tenant, string $from, string $to): float
    {
        return (float) Appointment::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('paid_at')
            ->whereDate('scheduled_date', '>=', $from)
            ->whereDate('scheduled_date', '<=', $to)
            ->sum(DB::raw(Appointment::DUE_SQL));
    }
}
