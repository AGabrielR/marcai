<?php

namespace App\Console\Commands;

use App\Services\QuoteService;
use Illuminate\Console\Command;

class ExpireQuoteDeposits extends Command
{
    protected $signature = 'marcai:orcamentos-sinal';

    protected $description = 'Libera o horário dos orçamentos cujo sinal não chegou no prazo';

    public function handle(QuoteService $quotes, \App\Services\DepositService $deposits): int
    {
        $count = $quotes->expireDeposits() + $deposits->expire();

        $this->line($count === 1 ? '1 horário liberado por falta de sinal.' : "{$count} horários liberados por falta de sinal.");

        return self::SUCCESS;
    }
}
