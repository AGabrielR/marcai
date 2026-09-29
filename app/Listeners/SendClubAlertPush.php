<?php

namespace App\Listeners;

use App\Events\ClubAlert;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendClubAlertPush implements ShouldQueue
{
    public function __construct(protected WebPushService $push) {}

    public function handle(ClubAlert $event): void
    {
        if (! $this->push->enabled()) {
            return;
        }

        $this->push->sendToOwners($event->tenant, [
            'tag' => 'club-alert',
            'title' => $event->title(),
            'body' => $event->body(),
            'url' => '/painel/clube?aba=mensalidades',
            'renotify' => true,
        ]);
    }
}
