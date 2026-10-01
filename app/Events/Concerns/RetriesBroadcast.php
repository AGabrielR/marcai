<?php

namespace App\Events\Concerns;

trait RetriesBroadcast
{
    public int $tries = 4;

    public array $backoff = [5, 15, 30];
}
