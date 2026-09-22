<?php

namespace App\Events;

use App\Models\Appointment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AppointmentCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Appointment $appointment) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.'.$this->appointment->tenant_id.'.appointments'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'appointment.created';
    }

    public function broadcastWith(): array
    {
        $tenant = $this->appointment->tenant;

        return [
            'id' => $this->appointment->id,
            'code' => $this->appointment->code,
            'is_order' => (bool) $tenant?->sellsProducts(),
            'customer_name' => $this->appointment->customer_name,
            'customer_phone' => $this->appointment->customer_phone,
            'service' => $this->appointment->service?->name,
            'service_color' => $this->appointment->service?->color,
            'location' => $this->appointment->location?->name,
            'professional' => $this->appointment->professional?->name,
            'fulfillment' => $this->appointment->fulfillment?->label(),
            'delivery_address' => $this->appointment->delivery_address,
            'price' => $this->appointment->price,
            'scheduled_date' => $this->appointment->scheduled_date->format('d/m/Y'),
            'start_time' => substr($this->appointment->start_time, 0, 5),
            'end_time' => substr($this->appointment->end_time, 0, 5),
            'items' => $this->appointment->items->map(fn ($item) => [
                'name' => $item->name,
                'quantity' => $item->quantity,
            ])->values(),
        ];
    }
}
