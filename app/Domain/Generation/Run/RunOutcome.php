<?php

namespace App\Domain\Generation\Run;

/** What the job does after one delivery: wait (release back to the queue) or stop. */
final readonly class RunOutcome
{
    private function __construct(public ?int $releaseAfterSeconds, public string $reason) {}

    public static function wait(string $reason): self
    {
        return new self((int) config('generation.wait_release_seconds'), $reason);
    }

    public static function done(string $reason): self
    {
        return new self(null, $reason);
    }
}
