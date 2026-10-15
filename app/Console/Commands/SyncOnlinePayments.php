<?php

namespace App\Console\Commands;

use App\Services\OnlinePaymentService;
use App\Services\PlatformPaymentService;
use Illuminate\Console\Command;

class SyncOnlinePayments extends Command
{
    protected $signature = 'marcai:pagamentos-online';

    protected $description = 'Confere os Pix em aberto e libera os horários que não foram pagos no prazo';

    public function handle(OnlinePaymentService $payments, PlatformPaymentService $platform): int
    {
        $platformChecked = $platform->syncPending();

        if ($platformChecked) {
            $this->line("Pix de mensalidade do Marcaí conferidos: {$platformChecked}.");
        }

        if (! $payments->enabled()) {
            return self::SUCCESS;
        }

        $checked = $payments->syncPending();
        $expired = $payments->expireHolds();

        if ($checked || $expired) {
            $this->line("Pix conferidos: {$checked}. Horários liberados por falta de pagamento: {$expired}.");
        }

        return self::SUCCESS;
    }
}
