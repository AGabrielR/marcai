<?php

namespace App\Listeners;

use App\Events\AppointmentCreated;
use App\Services\ProspectService;

class MarkProspectTested
{
    public function __construct(protected ProspectService $prospects) {}

    public function handle(AppointmentCreated $event): void
    {
        $tenant = $event->appointment->tenant;

        if ($tenant) {
            $this->prospects->markTested($tenant);
        }
    }
}
