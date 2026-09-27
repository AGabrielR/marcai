<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DeployReportLogTest extends TestCase
{
    public function test_the_deploy_channel_writes_one_readable_line_per_entry(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'deploy-report');
        config(['logging.channels.deploy.path' => $path]);
        Log::forgetChannel('deploy');

        Log::channel('deploy')->info('Clientes ligados aos agendamentos existentes.', ['customers_created' => 14, 'skipped' => 0]);
        Log::channel('deploy')->info('Sem contexto.');

        $this->assertSame(
            ['Clientes ligados aos agendamentos existentes. {"customers_created":14,"skipped":0}', 'Sem contexto.'],
            array_map('rtrim', file($path, FILE_IGNORE_NEW_LINES))
        );

        unlink($path);
    }
}
