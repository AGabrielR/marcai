<?php

namespace App\Console\Commands;

use App\Support\CustomerBackfill;
use Illuminate\Console\Command;

class LinkCustomers extends Command
{
    protected $signature = 'marcai:clientes';

    protected $description = 'Liga a um cliente os agendamentos que ainda não têm cliente (idempotente)';

    public function handle(): int
    {
        $result = (new CustomerBackfill)->run();

        $this->info("Clientes criados: {$result['customers_created']}");
        $this->info("Agendamentos ligados: {$result['appointments_linked']}");
        $this->info("Recorrências ligadas: {$result['series_linked']}");
        $this->info("Agendamentos sem telefone válido (ficaram sem cliente): {$result['skipped']}");

        return self::SUCCESS;
    }
}
