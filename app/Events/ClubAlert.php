<?php

namespace App\Events;

use App\Events\Concerns\RetriesBroadcast;
use App\Models\Tenant;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ClubAlert implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels, RetriesBroadcast;

    public function __construct(
        public Tenant $tenant,
        public array $cancelled = [],
        public array $ending = [],
        public array $created = [],
        public array $skipped = [],
        public array $renewals = [],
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
            'url' => $this->url(),
        ];
    }

    public function url(): string
    {
        return $this->cancelled === [] && $this->ending === [] && $this->created === [] && $this->renewals === []
            ? '/painel/clube?aba=membros'
            : '/painel/clube?aba=mensalidades';
    }

    public function title(): string
    {
        return match (true) {
            $this->renewals !== [] && $this->cancelled === [] && $this->ending === [] => count($this->renewals) === 1
                ? 'Pacote encerrado: cobre a renovação'
                : count($this->renewals).' pacotes encerrados: cobre as renovações',
            $this->skipped !== [] && $this->cancelled === [] && $this->ending === [] && $this->created === [] => $this->tenant->sellsProducts()
                ? (count($this->skipped) === 1 ? 'Um pedido fixo não coube na agenda' : count($this->skipped).' pedidos fixos não couberam na agenda')
                : (count($this->skipped) === 1 ? 'Um horário fixo não coube na agenda' : count($this->skipped).' horários fixos não couberam na agenda'),
            count($this->cancelled) === 1 => 'Assinatura encerrada',
            count($this->cancelled) > 1 => count($this->cancelled).' assinaturas encerradas',
            count($this->ending) === 1 => 'Assinatura encerra amanhã',
            count($this->ending) > 1 => count($this->ending).' assinaturas encerram amanhã',
            count($this->created) === 1 => '1 mensalidade de assinatura para cobrar',
            default => count($this->created).' mensalidades de assinatura para cobrar',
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

        if ($this->renewals) {
            $lines[] = 'Acabou o pacote de: '.implode(', ', $this->renewals).'. O próximo atendimento só depois do pagamento; mande a cobrança pronta pelo WhatsApp em Mensalidades.';
        }

        if ($this->skipped) {
            $lines[] = $this->tenant->sellsProducts()
                ? 'Pedido fixo não criado (janela cheia, dia fechado ou produto indisponível): '.implode('; ', $this->skipped).'.'
                : 'Horário fixo não marcado (horário ocupado, dia fechado ou serviço fora do plano), remarque à mão: '.implode('; ', $this->skipped).'.';
        }

        return implode(' ', $lines);
    }
}
