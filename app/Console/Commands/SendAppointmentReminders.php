<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\ReminderService;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:remind {--tenant= : Limit to a single tenant slug}';

    protected $description = 'Broadcast a reminder for every appointment starting within the tenant lead time';

    public function handle(ReminderService $reminders): int
    {
        $tenant = null;

        if ($slug = $this->option('tenant')) {
            $tenant = Tenant::where('slug', $slug)->first();

            if (! $tenant) {
                $this->error("Tenant [{$slug}] not found.");

                return self::FAILURE;
            }
        }

        $sent = $reminders->dispatchDue($tenant);

        $this->info("Reminders broadcast: {$sent}");

        return self::SUCCESS;
    }
}
