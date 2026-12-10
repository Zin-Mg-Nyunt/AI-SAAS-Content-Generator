<?php

namespace App\Domain\Generation\Run;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\Models\Generation;
use App\Domain\Providers\Contracts\StreamSink;
use App\Domain\Providers\Exceptions\StreamStopped;
use Illuminate\Support\Facades\DB;

/**
 * Receives the provider stream inside the worker (HLD B2.1 step 10, C5.1, C6; D-028 final).
 *
 * - The first non-empty text is written at once by the accept transaction: lock the generation
 *   row; only if it is `processing` with this run's claim token, set `streaming` +
 *   `first_token_at` and insert chunk seq 1. From then on output counts as accepted.
 * - Later text is buffered and flushed about every 250 ms or 200 characters, each flush a short
 *   transaction that locks only the generation row and writes only while it is `streaming` with
 *   this claim token. That flush is the cancel check while streaming; no extra status query.
 * - While waiting for the first token the status is read about once a second (one primary-key
 *   read), and a heartbeat is written at least every `heartbeat_seconds`.
 * Any failed check throws StreamStopped: the driver closes the HTTP stream and nothing more is
 * stored. No lock is ever held while waiting on the provider.
 */
class WorkerStreamSink implements StreamSink
{
    public string $acceptedText = '';

    public ?int $inputTokens = null;

    public ?int $outputTokens = null;

    private string $buffer = '';

    private bool $accepted = false;

    private int $lastFlushMs;

    private int $lastCheckMs;

    private int $lastHeartbeatMs;

    public function __construct(
        private string $generationId,
        private string $claimToken,
        private GenerationEvents $events,
    ) {
        $this->lastFlushMs = $this->lastCheckMs = $this->lastHeartbeatMs = $this->nowMs();
    }

    public function onFirstToken(): void {}

    public function onText(string $delta): void
    {
        $this->buffer .= $delta;

        if (! $this->accepted
            || mb_strlen($this->buffer) >= (int) config('generation.stream.flush_chars')
            || $this->nowMs() - $this->lastFlushMs >= (int) config('generation.stream.flush_ms')) {
            $this->flush();
        }
    }

    public function onUsage(int $in, int $out): void
    {
        $this->inputTokens = $in;
        $this->outputTokens = $out;
    }

    public function onWaiting(): void
    {
        $now = $this->nowMs();

        if ($this->accepted && $this->buffer !== '' && $now - $this->lastFlushMs >= (int) config('generation.stream.flush_ms')) {
            $this->flush();

            return;
        }

        if (! $this->accepted && $now - $this->lastCheckMs >= (int) config('generation.cancel_check_ms')) {
            $this->lastCheckMs = $now;
            $row = Generation::query()->whereKey($this->generationId)->first(['status', 'claim_token']);

            if ($row === null || $row->status !== GenerationStatus::Processing || $row->claim_token !== $this->claimToken) {
                $this->stop();
            }
        }

        if ($now - $this->lastHeartbeatMs >= (int) config('generation.heartbeat_seconds') * 1000) {
            $this->heartbeat();
        }
    }

    /** Writes any buffered text; also called once after the provider stream ended. */
    public function flush(): void
    {
        if ($this->buffer === '') {
            return;
        }

        $text = $this->buffer;

        $written = DB::transaction(function () use ($text): bool {
            $generation = Generation::query()->whereKey($this->generationId)->lockForUpdate()->first();
            $expected = $this->accepted ? GenerationStatus::Streaming : GenerationStatus::Processing;

            if ($generation === null || $generation->status !== $expected || $generation->claim_token !== $this->claimToken) {
                return false;
            }

            $generation->forceFill($this->accepted
                ? ['heartbeat_at' => now()]
                : ['status' => GenerationStatus::Streaming, 'first_token_at' => now(), 'heartbeat_at' => now()])->save();

            $this->events->append($generation, StreamEventType::Chunk, $text);

            return true;
        });

        if (! $written) {
            $this->stop();
        }

        $this->accepted = true;
        $this->acceptedText .= $text;
        $this->buffer = '';
        $this->lastFlushMs = $this->lastHeartbeatMs = $this->nowMs();
    }

    public function hasAcceptedOutput(): bool
    {
        return $this->accepted;
    }

    private function heartbeat(): void
    {
        $updated = Generation::query()
            ->whereKey($this->generationId)
            ->where('status', ($this->accepted ? GenerationStatus::Streaming : GenerationStatus::Processing)->value)
            ->where('claim_token', $this->claimToken)
            ->update(['heartbeat_at' => now()]);

        if ($updated !== 1) {
            $this->stop();
        }

        $this->lastHeartbeatMs = $this->nowMs();
    }

    private function stop(): never
    {
        $this->buffer = '';

        throw new StreamStopped('The generation is no longer this run\'s to write (cancelled or failed by the watchdog).');
    }

    private function nowMs(): int
    {
        return (int) now()->getPreciseTimestamp(3);
    }
}
