<?php

namespace App\Listeners;

use App\Events\AppointmentCreated;
use App\Events\AppointmentReminder;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendAppointmentPush implements ShouldQueue
{
    public $queue = 'default';

    public function __construct(protected WebPushService $push) {}

    public function handle(AppointmentCreated|AppointmentReminder $event): void
    {
        if (! $this->push->enabled()) {
            return;
        }

        $appointment = $event->appointment;
        $tenant = $appointment->tenant;

        if (! $tenant) {
            return;
        }

        $this->push->sendToAgenda($tenant, $appointment->professional_id, $event instanceof AppointmentCreated
            ? $this->created($event)
            : $this->reminder($event));
    }

    protected function created(AppointmentCreated $event): array
    {
        $data = $event->broadcastWith();
        $isOrder = $data['is_order'];

        $summary = $isOrder && $data['items']->isNotEmpty()
            ? $data['items']->map(fn ($item) => "{$item['quantity']}x {$item['name']}")->implode(', ')
            : $data['service'];

        return [
            'tag' => 'created-'.$data['id'],
            'title' => $isOrder ? 'Novo pedido' : 'Novo agendamento',
            'body' => "{$data['customer_name']} · {$summary} · {$data['scheduled_date']} às {$data['start_time']}",
            'url' => $isOrder ? '/painel/agendamentos' : '/painel/dashboard',
            'renotify' => true,
        ];
    }

    protected function reminder(AppointmentReminder $event): array
    {
        $data = $event->broadcastWith();

        return [
            'tag' => 'reminder-'.$data['id'],
            'title' => "Começa em {$data['minutes_ahead']} min",
            'body' => "{$data['customer_name']} · {$data['service']} · {$data['start_time']}",
            'url' => '/painel/dashboard',
            'renotify' => true,
        ];
    }
}
