<?php

namespace App\Console\Commands;

use App\Services\PresenceService;
use Illuminate\Console\Command;

class SweepPresence extends Command
{
    protected $signature = 'marcai:online';

    protected $description = 'Tira da lista de online quem fechou a tela sem avisar e atualiza a tela do administrador';

    public function handle(PresenceService $presence): int
    {
        $presence->sweep();
        $online = $presence->snapshot()['totals'];

        $this->line("Online agora: {$online['users']} com login e {$online['visitors']} visitante(s).");

        return self::SUCCESS;
    }
}
