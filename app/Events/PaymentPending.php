<?php

namespace App\Events;

use App\Events\Concerns\RetriesBroadcast;
use App\Models\Tenant;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentPending implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels, RetriesBroadcast;

    public function __construct(
        public Tenant $tenant,
        public int $count,
        public float $total,
        public array $samples = [],
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.'.$this->tenant->id.'.appointments'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'payment.pending';
    }

    public function broadcastWith(): array
    {
        return [
            'count' => $this->count,
            'total' => $this->total,
            'samples' => $this->samples,
        ];
    }
}
