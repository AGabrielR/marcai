<?php

namespace App\Console\Commands;

use App\Events\ClubAlert;
use App\Services\StandingOrderService;
use Illuminate\Console\Command;

class GenerateStandingOrders extends Command
{
    protected $signature = 'clube:pedidos-fixos';

    protected $description = 'Create the orders of every active club standing order for the next days, and warn the owner about the ones that did not fit';

    public function handle(StandingOrderService $standing): int
    {
        $digests = $standing->generate();

        foreach ($digests as $digest) {
            if ($digest['tenant'] && $digest['skipped'] !== []) {
                ClubAlert::dispatch($digest['tenant'], skipped: $digest['skipped']);
            }
        }

        $sum = fn (string $list) => array_sum(array_map(fn ($digest) => count($digest[$list]), $digests));

        $this->info("Pedidos fixos criados: {$sum('created')}");
        $this->info("Pedidos fixos que não couberam: {$sum('skipped')}");

        return self::SUCCESS;
    }
}
