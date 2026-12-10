<?php

namespace App\Domain\Generation\Enums;

/** Stored, replayable stream events (HLD C6). `queued`, `reconnect` and pings are sent but never stored. */
enum StreamEventType: string
{
    case Chunk = 'chunk';
    case Done = 'done';
    case Incomplete = 'incomplete';
    case Error = 'error';
    case Cancelled = 'cancelled';

    public function isFinal(): bool
    {
        return $this !== self::Chunk;
    }
}
