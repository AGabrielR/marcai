<?php

namespace App\Console\Commands;

use App\Services\ProspectService;
use Illuminate\Console\Command;

class ExpireDemoPages extends Command
{
    protected $signature = 'marcai:demos-vencidas';

    protected $description = 'Tira do ar as páginas de demonstração de prospecção que passaram do prazo';

    public function handle(ProspectService $prospects): int
    {
        $count = $prospects->expireDemos();

        $this->line($count === 1 ? '1 página de demonstração saiu do ar.' : "{$count} páginas de demonstração saíram do ar.");

        return self::SUCCESS;
    }
}
