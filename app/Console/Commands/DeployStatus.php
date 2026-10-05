<?php

namespace App\Console\Commands;

use App\Services\DeployService;
use Illuminate\Console\Command;

class DeployStatus extends Command
{
    protected $signature = 'marcai:deploy-status {--deployed-at= : quando a versão no ar foi publicada (ISO 8601)}';

    protected $description = 'Guarda o que está no ar e o que espera a janela de deploy (lido da entrada padrão, enviado pelo deploy.sh)';

    public function handle(DeployService $deploys): int
    {
        $input = '';

        while (($line = fgets(STDIN)) !== false) {
            $input .= $line;
        }

        $status = $deploys->writeStatus($input, $this->option('deployed-at') ?: null);

        $this->line(count($status['pending']).' commit(s) esperando.');

        return self::SUCCESS;
    }
}
