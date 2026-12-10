<?php

namespace App\Domain\Operations\Jobs;

use App\Domain\Operations\Heartbeat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Dispatched by the scheduler; proves a queue worker is processing jobs. */
class QueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        Heartbeat::beat(Heartbeat::QUEUE);
    }
}
