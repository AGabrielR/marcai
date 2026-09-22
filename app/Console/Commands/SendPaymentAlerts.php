<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\PaymentAlertService;
use Illuminate\Console\Command;

class SendPaymentAlerts extends Command
{
    protected $signature = 'payments:alert {--tenant= : Limit to a single tenant slug}';

    protected $description = 'Warn every tenant about delivered orders that are still unpaid';

    public function handle(PaymentAlertService $alerts): int
    {
        $tenant = null;

        if ($slug = $this->option('tenant')) {
            $tenant = Tenant::where('slug', $slug)->first();

            if (! $tenant) {
                $this->error("Tenant [{$slug}] not found.");

                return self::FAILURE;
            }
        }

        $sent = $alerts->dispatchDue($tenant);

        $this->info("Payment alerts broadcast: {$sent}");

        return self::SUCCESS;
    }
}
