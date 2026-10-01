<?php

namespace App\Events;

use App\Events\Concerns\RetriesBroadcast;
use App\Models\Announcement;
use App\Support\AnnouncementChannels;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class AnnouncementPublished implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels, RetriesBroadcast;

    public function __construct(
        public Announcement $announcement,
        public array $recipients,
        public string $sender,
    ) {}

    public function broadcastOn(): array
    {
        return array_map(
            fn (array $recipient) => new PrivateChannel(AnnouncementChannels::user($recipient['tenant_id'], $recipient['user_id'])),
            $this->recipients
        );
    }

    public function broadcastAs(): string
    {
        return 'announcement.published';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->announcement->id,
            'title' => $this->announcement->title,
            'excerpt' => Str::limit($this->announcement->body, 140),
            'highlight' => $this->announcement->highlight,
            'sender' => $this->sender,
        ];
    }

    public function userIds(): array
    {
        return array_column($this->recipients, 'user_id');
    }
}
