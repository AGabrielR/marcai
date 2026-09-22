<?php

namespace App\Listeners;

use App\Events\PaymentPending;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendPaymentAlertPush implements ShouldQueue
{
    public function __construct(protected WebPushService $push) {}

    public function handle(PaymentPending $event): void
    {
        if (! $this->push->enabled()) {
            return;
        }

        $total = number_format($event->total, 2, ',', '.');

        $this->push->sendToTenant($event->tenant, [
            'tag' => 'payments-pending',
            'title' => $event->count === 1 ? '1 pedido entregue sem pagamento' : "{$event->count} pedidos entregues sem pagamento",
            'body' => "R$ {$total} a receber. Toque para ver quem cobrar.",
            'url' => '/painel/cobrancas',
            'renotify' => true,
        ]);
    }
}
