<?php

namespace App\Events;

use App\Models\Appointment;
use App\Support\WhatsAppMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AppointmentReminder implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Appointment $appointment,
        public int $minutesAhead,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.'.$this->appointment->tenant_id.'.appointments'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'appointment.reminder';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->appointment->id,
            'code' => $this->appointment->code,
            'customer_name' => $this->appointment->customer_name,
            'customer_phone' => $this->appointment->customer_phone,
            'service' => $this->appointment->service?->name,
            'service_color' => $this->appointment->service?->color,
            'location' => $this->appointment->location?->name,
            'location_address' => $this->appointment->location?->address,
            'scheduled_date' => $this->appointment->scheduled_date->toDateString(),
            'start_time' => substr($this->appointment->start_time, 0, 5),
            'end_time' => substr($this->appointment->end_time, 0, 5),
            'whatsapp_url' => WhatsAppMessage::linkFor($this->appointment),
            'minutes_ahead' => $this->minutesAhead,
        ];
    }
}
