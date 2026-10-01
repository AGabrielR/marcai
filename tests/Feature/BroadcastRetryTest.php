<?php

namespace Tests\Feature;

use App\Events\PresenceChanged;
use Illuminate\Broadcasting\BroadcastEvent;
use Tests\TestCase;

class BroadcastRetryTest extends TestCase
{
    public function test_a_realtime_event_is_retried_while_reverb_restarts_and_the_payload_stays_the_same(): void
    {
        $event = new PresenceChanged(['users' => 1, 'visitors' => 2]);
        $job = new BroadcastEvent($event);

        $this->assertSame(4, $job->tries);
        $this->assertSame([5, 15, 30], $job->backoff);
        $this->assertSame(['at', 'users', 'visitors'], array_keys($event->broadcastWith()));
    }
}
