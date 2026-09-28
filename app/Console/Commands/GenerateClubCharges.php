<?php

namespace App\Console\Commands;

use App\Services\ClubService;
use Illuminate\Console\Command;

class GenerateClubCharges extends Command
{
    protected $signature = 'clube:mensalidades';

    protected $description = 'End memberships whose fee is unpaid past the grace days, then create the charge of every active membership that entered a new period';

    public function handle(ClubService $clubs): int
    {
        $cancelled = $clubs->cancelOverdue();
        $created = $clubs->generateCharges();

        $this->info("Assinaturas encerradas por falta de pagamento: {$cancelled}");
        $this->info("Mensalidades criadas: {$created}");

        return self::SUCCESS;
    }
}
