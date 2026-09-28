<?php

namespace App\Console\Commands;

use App\Services\ClubService;
use Illuminate\Console\Command;

class GenerateClubCharges extends Command
{
    protected $signature = 'clube:mensalidades';

    protected $description = 'Create the monthly club charge of every active membership that entered a new period';

    public function handle(ClubService $clubs): int
    {
        $created = $clubs->generateCharges();

        $this->info("Mensalidades criadas: {$created}");

        return self::SUCCESS;
    }
}
