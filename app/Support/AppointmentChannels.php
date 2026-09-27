<?php

namespace App\Support;

use App\Models\Appointment;
use Illuminate\Broadcasting\PrivateChannel;

class AppointmentChannels
{
    public static function tenant(int $tenantId): string
    {
        return "tenant.{$tenantId}.appointments";
    }

    public static function professional(int $tenantId, int $professionalId): string
    {
        return "tenant.{$tenantId}.professional.{$professionalId}.appointments";
    }

    public static function for(Appointment $appointment): array
    {
        $channels = [new PrivateChannel(self::tenant($appointment->tenant_id))];

        if ($appointment->professional_id) {
            $channels[] = new PrivateChannel(self::professional($appointment->tenant_id, $appointment->professional_id));
        }

        return $channels;
    }
}
