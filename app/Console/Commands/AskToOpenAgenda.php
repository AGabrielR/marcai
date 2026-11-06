<?php

namespace App\Console\Commands;

use App\Enums\BookingWindow;
use App\Models\Tenant;
use App\Services\WebPushService;
use App\Support\BookingRelease;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AskToOpenAgenda extends Command
{
    protected $signature = 'marcai:abrir-agenda';

    protected $description = 'Avisa o dono no dia de abrir a agenda do mês seguinte, quando a abertura depende da confirmação dele';

    public function handle(WebPushService $push): int
    {
        $asked = 0;

        Tenant::query()
            ->where('active', true)
            ->where('booking_window', BookingWindow::Mensal->value)
            ->where('release_confirmation', true)
            ->each(function (Tenant $tenant) use ($push, &$asked) {
                $release = BookingRelease::for($tenant);
                $month = $release->closedMonth?->toDateString();

                if (! $release->waitingOwner || $tenant->release_notified_month?->toDateString() === $month) {
                    return;
                }

                $tenant->forceFill(['release_notified_month' => $month])->save();

                $sent = $push->sendToOwners($tenant, [
                    'tag' => 'open-agenda-'.$month,
                    'title' => 'Abrir a agenda de '.$release->closedMonthName().'?',
                    'body' => 'Confira a escala e abra o mês para os clientes agendarem.',
                    'url' => $tenant->url.'/painel/configuracoes?aba=schedule',
                    'renotify' => true,
                ]);

                Log::info('Aviso de abrir a agenda', ['tenant_id' => $tenant->id, 'month' => $month, 'sent' => $sent]);
                $asked++;
            });

        $this->line($asked === 1 ? '1 negócio avisado.' : "{$asked} negócios avisados.");

        return self::SUCCESS;
    }
}
