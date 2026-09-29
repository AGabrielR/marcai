<?php

namespace App\Events;

use App\Models\Tenant;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ClubAlert implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Tenant $tenant,
        public array $cancelled = [],
        public array $ending = [],
        public array $created = [],
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('tenant.'.$this->tenant->id.'.appointments'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'club.alert';
    }

    public function broadcastWith(): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
        ];
    }

    public function title(): string
    {
        return match (true) {
            count($this->cancelled) === 1 => 'Assinatura do clube encerrada',
            count($this->cancelled) > 1 => count($this->cancelled).' assinaturas do clube encerradas',
            count($this->ending) === 1 => 'Assinatura do clube encerra amanhã',
            count($this->ending) > 1 => count($this->ending).' assinaturas do clube encerram amanhã',
            count($this->created) === 1 => '1 mensalidade do clube para cobrar',
            default => count($this->created).' mensalidades do clube para cobrar',
        };
    }

    public function body(): string
    {
        $lines = [];

        if ($this->cancelled) {
            $lines[] = 'Sem pagamento: '.implode(', ', $this->cancelled).'.';
        }

        if ($this->ending) {
            $lines[] = 'Encerra amanhã se o pagamento não for registrado: '.implode(', ', $this->ending).'.';
        }

        if ($this->created) {
            $lines[] = 'Mensalidade nova: '.implode(', ', $this->created).'.';
        }

        return implode(' ', $lines);
    }
}
