<?php

namespace App\Events;

use App\Events\Concerns\RetriesBroadcast;
use App\Models\Tenant;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class QuoteAlert implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels, RetriesBroadcast;

    public function __construct(
        public Tenant $tenant,
        public string $title,
        public string $body,
        public string $url,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.'.$this->tenant->id.'.appointments'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'quote.alert';
    }

    public function broadcastWith(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
        ];
    }
}
