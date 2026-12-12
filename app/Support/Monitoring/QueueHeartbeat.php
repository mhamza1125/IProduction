<?php

namespace App\Support\Monitoring;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Dispatched every five minutes; when a worker runs it, the queue is alive (P18). */
class QueueHeartbeat implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function handle(Heartbeats $heartbeats): void
    {
        $heartbeats->beat(Heartbeats::QUEUE);
    }
}
