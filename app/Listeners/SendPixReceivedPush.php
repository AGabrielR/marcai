<?php

namespace App\Listeners;

use App\Events\PixReceived;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendPixReceivedPush implements ShouldQueue
{
    public function __construct(protected WebPushService $push) {}

    public function handle(PixReceived $event): void
    {
        if (! $this->push->enabled()) {
            return;
        }

        $this->push->sendToOwners($event->tenant, [
            'tag' => 'pix-'.$event->paymentId,
            'title' => $event->title,
            'body' => $event->body,
            'url' => $event->url,
            'renotify' => true,
        ]);
    }
}
