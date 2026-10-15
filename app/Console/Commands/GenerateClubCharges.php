<?php

namespace App\Console\Commands;

use App\Events\ClubAlert;
use App\Services\ClubService;
use Illuminate\Console\Command;

class GenerateClubCharges extends Command
{
    protected $signature = 'clube:mensalidades';

    protected $description = 'End memberships whose fee is unpaid past the grace days, then create the charge of every active membership that entered a new period';

    public function handle(ClubService $clubs): int
    {
        $digests = $clubs->daily();

        foreach ($digests as $digest) {
            if ($digest['tenant']) {
                ClubAlert::dispatch($digest['tenant'], $digest['cancelled'], $digest['ending'], $digest['created'], renewals: $digest['renewals'] ?? []);
            }
        }

        $sum = fn (string $list) => array_sum(array_map(fn ($digest) => count($digest[$list]), $digests));

        $this->info("Assinaturas encerradas por falta de pagamento: {$sum('cancelled')}");
        $this->info("Assinaturas que encerram amanhã: {$sum('ending')}");
        $this->info("Mensalidades criadas: {$sum('created')}");

        return self::SUCCESS;
    }
}
