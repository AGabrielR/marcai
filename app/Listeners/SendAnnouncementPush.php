<?php

namespace App\Listeners;

use App\Events\AnnouncementPublished;
use App\Services\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Str;

class SendAnnouncementPush implements ShouldQueue
{
    public $queue = 'default';

    public function __construct(protected WebPushService $push) {}

    public function handle(AnnouncementPublished $event): void
    {
        if (! $this->push->enabled()) {
            return;
        }

        $announcement = $event->announcement;

        $this->push->sendToUsers($event->userIds(), [
            'tag' => 'announcement-'.$announcement->id,
            'title' => $event->sender.': '.$announcement->title,
            'body' => Str::limit($announcement->body, 140),
            'url' => '/painel/avisos/'.$announcement->id,
            'renotify' => true,
        ]);
    }
}
