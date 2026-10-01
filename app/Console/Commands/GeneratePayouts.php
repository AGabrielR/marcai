<?php

namespace App\Console\Commands;

use App\Services\PayoutService;
use Illuminate\Console\Command;

class GeneratePayouts extends Command
{
    protected $signature = 'marcai:repasses';

    protected $description = 'Fecha os repasses de comissão do mês anterior para cada parceiro';

    public function handle(PayoutService $payouts): int
    {
        $month = $payouts->previousMonth();
        $generated = $payouts->generate($month);

        $this->line('Repasses de '.PayoutService::periodLabel($month->format('Y-m')).': '.$generated->count().' parceiro(s), R$ '
            .number_format((float) $generated->sum('amount'), 2, ',', '.').'.');

        return self::SUCCESS;
    }
}
