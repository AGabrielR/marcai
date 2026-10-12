<?php

namespace App\Console\Commands;

use App\Services\OnlinePaymentService;
use Illuminate\Console\Command;

class SyncOnlinePayments extends Command
{
    protected $signature = 'marcai:pagamentos-online';

    protected $description = 'Confere os Pix em aberto e libera os horários que não foram pagos no prazo';

    public function handle(OnlinePaymentService $payments): int
    {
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
