<?php

namespace App\Events;

use App\Events\Concerns\RetriesBroadcast;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class PresenceChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, RetriesBroadcast;

    public const CHANNEL = 'platform.presence';

    public function __construct(public array $totals = ['users' => 0, 'visitors' => 0]) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::CHANNEL)];
    }

    public function broadcastAs(): string
    {
        return 'presence.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'at' => now()->timestamp,
            'users' => (int) ($this->totals['users'] ?? 0),
            'visitors' => (int) ($this->totals['visitors'] ?? 0),
        ];
    }
}
