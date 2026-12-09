<?php

namespace App\Domain\Providers\Contracts;

use App\Domain\Providers\Exceptions\StreamStopped;

/**
 * Receives a call's output as it streams (HLD C4.2). Any method may throw StreamStopped to end the
 * call (for example, a cancel); the driver then closes the connection and rethrows it.
 */
interface StreamSink
{
    /** Once, before the first text. */
    public function onFirstToken(): void;

    public function onText(string $delta): void;

    /** Once, at the end, from the provider's own count. `$out` includes thinking tokens. */
    public function onUsage(int $in, int $out): void;

    /**
     * About every `ai.timeouts.poll` seconds while no data arrives, before the first token or when
     * output stalls, so the worker can check for a cancel (HLD C5.1; D-046 adds this hook).
     *
     * @throws StreamStopped
     */
    public function onWaiting(): void;
}
