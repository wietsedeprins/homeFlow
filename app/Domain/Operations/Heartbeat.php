<?php

namespace App\Domain\Operations;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Proof that background processes are alive (ADR 0015): the scheduler beats every minute and a
 * queued job every five minutes. Monitoring alerts when a beat is too old.
 */
final class Heartbeat
{
    public const SCHEDULER = 'scheduler';

    public const QUEUE = 'queue';

    public static function beat(string $name): void
    {
        Cache::forever("homeflow:heartbeat:{$name}", now()->getTimestamp());
    }

    public static function last(string $name): ?Carbon
    {
        $timestamp = Cache::get("homeflow:heartbeat:{$name}");

        return is_int($timestamp) ? Carbon::createFromTimestamp($timestamp) : null;
    }
}
