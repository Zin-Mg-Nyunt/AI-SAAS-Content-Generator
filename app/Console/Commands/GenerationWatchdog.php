<?php

namespace App\Console\Commands;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Generation\Models\Generation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every 30 s (HLD C5, C5.1): fails claimed generations whose worker stopped sending heartbeats for
 * 60 s, and expires generations queued longer than the queue wait expiry whose job was lost. Each
 * one is ended through GenerationLifecycle, which re-checks it under the row lock.
 */
#[Signature('app:generation-watchdog')]
#[Description('Fail generations without a worker heartbeat and expire generations that waited too long (HLD C5.1)')]
class GenerationWatchdog extends Command
{
    public function handle(GenerationLifecycle $lifecycle): int
    {
        $stale = Generation::query()
            ->whereIn('status', [GenerationStatus::Processing->value, GenerationStatus::Streaming->value])
            ->where(fn ($query) => $query
                ->whereNull('heartbeat_at')
                ->orWhere('heartbeat_at', '<', now()->subSeconds((int) config('generation.watchdog.stale_heartbeat_seconds'))))
            ->orderBy('queued_at')
            ->limit(100)
            ->pluck('id');

        $expired = Generation::query()
            ->where('status', GenerationStatus::Queued->value)
            ->where('queued_at', '<=', now()->subSeconds((int) config('generation.queue_wait_expiry_seconds')))
            ->orderBy('queued_at')
            ->limit(100)
            ->pluck('id');

        $failedCount = $stale->filter(fn (string $id) => $lifecycle->failStale($id))->count();
        $expiredCount = $expired->filter(fn (string $id) => $lifecycle->expire($id))->count();

        $this->components->info("Failed {$failedCount} stale and expired {$expiredCount} queued generation(s).");

        return self::SUCCESS;
    }
}
