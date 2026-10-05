<?php

namespace App\Listeners;

use App\Events\QuoteAlert;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendQuoteAlertPush implements ShouldQueue
{
    public function __construct(protected WebPushService $push) {}

    public function handle(QuoteAlert $event): void
    {
        if (! $this->push->enabled()) {
            return;
        }

        $this->push->sendToOwners($event->tenant, [
            'tag' => 'quote-alert',
            'title' => $event->title,
            'body' => $event->body,
            'url' => $event->url,
            'renotify' => true,
        ]);
    }
}
