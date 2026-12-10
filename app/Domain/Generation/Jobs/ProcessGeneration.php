<?php

namespace App\Domain\Generation\Jobs;

use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Generation\Run\RunGeneration;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs one generation on the `generations` queue (HLD C5, C5.1). Job timeout 170 s with
 * failOnTimeout; any unhandled exception fails the job at once (maxExceptions 1) and is never
 * retried. While it waits for a slot it is released every `wait_release_seconds`; that is a wait,
 * not an attempt, and it may be re-delivered until queue wait expiry + a margin (retryUntil). The
 * exactly-once guarantees live on the generation row (RunGeneration), not in queue attempts.
 */
class ProcessGeneration implements ShouldQueue
{
    use Queueable;

    public int $timeout;

    public bool $failOnTimeout = true;

    public int $maxExceptions = 1;

    public function __construct(public string $generationId)
    {
        $this->onQueue('generations');
        $this->timeout = (int) config('generation.job_timeout');
    }

    public function handle(RunGeneration $run): void
    {
        $outcome = $run->run($this->generationId);

        if ($outcome->releaseAfterSeconds !== null) {
            $this->release($outcome->releaseAfterSeconds);
        }
    }

    /** Computed at dispatch, right after the generation was queued (HLD C5). */
    public function retryUntil(): CarbonInterface
    {
        return now()->addSeconds((int) config('generation.queue_wait_expiry_seconds') + (int) config('generation.retry_until_margin_seconds'));
    }

    /**
     * A still-queued generation becomes Expired with its credit released (HLD C5.1); any other
     * status is left to the watchdog, because the call may already have been sent.
     */
    public function failed(?Throwable $exception): void
    {
        app(GenerationLifecycle::class)->expire($this->generationId);
    }
}
