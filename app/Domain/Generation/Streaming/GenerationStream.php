<?php

namespace App\Domain\Generation\Streaming;

use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationStreamChunk;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Server-Sent Events for one generation (HLD C6, C6.2; D-025, D-027 Q6).
 *
 * Wire format: `id: <seq>`, `event: <type>`, `data: <JSON>` with chunk {text}, done {content_id,
 * content_html}, incomplete {reason}, error {code, message}, cancelled {credit}. Not stored and
 * sent without an id: `queued` (stream opened too early) and `reconnect` (~60 s rollover). A
 * `: ping` comment keeps proxies open. Stored events are replayed at once in seq order, never
 * paced, then the live loop polls for newer ones. Replay follows the C6.2 table: Failed,
 * Incomplete and Cancelled never resend text after a refresh (last event id 0), and after the
 * 10-minute window only the final event is sent, built from the database.
 *
 * At most one live stream per generation (HLD R15, D-048): each live stream records a token as the
 * generation's stream owner in the cache; an older stream that finds a newer token closes without a
 * frame, so a reconnect always works and one user can never hold several PHP processes per stream.
 */
class GenerationStream
{
    /**
     * @param  Closure(string): void  $write  receives each SSE frame
     */
    public function run(string $generationId, int $lastEventId, Closure $write): void
    {
        $write('retry: '.(int) config('generation.stream.retry_ms')."\n\n");

        $generation = Generation::query()->find($generationId);

        if ($generation === null) {
            return;
        }

        match ($generation->status) {
            GenerationStatus::Queued => $write($this->frame(null, 'queued', [])),
            GenerationStatus::Expired => null,
            GenerationStatus::Processing, GenerationStatus::Streaming => $this->live($generation, $lastEventId, $write),
            GenerationStatus::Completed => $this->replayEnded($generation, $lastEventId, $write, sendText: true),
            GenerationStatus::Cancelled => $this->sendFinal($generation, $lastEventId, $write),
            GenerationStatus::Failed, GenerationStatus::Incomplete => $this->replayEnded($generation, $lastEventId, $write, sendText: $lastEventId > 0),
        };
    }

    public static function ownerKey(string $generationId): string
    {
        return "generation-stream-owner:{$generationId}";
    }

    public static function replayAvailable(Generation $generation): bool
    {
        return $generation->ended_at === null
            || $generation->ended_at->gt(now()->subMinutes((int) config('generation.stream.replay_retention_minutes')));
    }

    /**
     * An ended generation: inside the window, stored events after the last id (only the final one
     * when `$sendText` is false); after it, the final event built from the database.
     *
     * @param  Closure(string): void  $write
     */
    private function replayEnded(Generation $generation, int $lastEventId, Closure $write, bool $sendText): void
    {
        if (! $sendText || ! self::replayAvailable($generation)) {
            $this->sendFinal($generation, $lastEventId, $write);

            return;
        }

        $lastSeq = $lastEventId;
        $sentFinal = $this->sendStored($generation, $lastEventId, $write, $lastSeq);

        if (! $sentFinal) {
            $this->sendFinal($generation, $lastSeq, $write);
        }
    }

    /**
     * Processing or streaming: every stored event after the last id at once, then poll for newer
     * ones until the final event, the connection-length limit (`reconnect`) or a disconnect.
     *
     * @param  Closure(string): void  $write
     */
    private function live(Generation $generation, int $lastEventId, Closure $write): void
    {
        $startedAt = microtime(true);
        $lastPingAt = $startedAt;
        $lastOwnerCheckAt = $startedAt;
        $lastSeq = $lastEventId;
        $ownerKey = self::ownerKey($generation->id);
        $ownerToken = Str::random(32);

        Cache::put($ownerKey, $ownerToken, (int) config('generation.stream.max_connection_seconds') + 10);

        while (true) {
            if ($this->sendStored($generation, $lastSeq, $write, $lastSeq)) {
                return;
            }

            $current = Generation::query()->find($generation->id, ['id', 'status', 'ended_at', 'failure_code', 'user_id']);

            if ($current === null) {
                return;
            }

            if ($current->status->isFinal()) {
                // Final status but its event is not stored (purged): send it from the row.
                if (! $this->sendStored($current, $lastSeq, $write, $lastSeq)) {
                    $this->sendFinal($current, $lastSeq, $write);
                }

                return;
            }

            $now = microtime(true);

            if ($now - $startedAt >= (int) config('generation.stream.max_connection_seconds')) {
                $write($this->frame(null, 'reconnect', []));

                return;
            }

            if ($now - $lastPingAt >= (int) config('generation.stream.ping_seconds')) {
                $write(": ping\n\n");
                $lastPingAt = $now;
            }

            if (connection_aborted() === 1) {
                return;
            }

            if (($now - $lastOwnerCheckAt) * 1000 >= (int) config('generation.stream.owner_check_ms')) {
                $lastOwnerCheckAt = $now;
                $owner = Cache::get($ownerKey);

                // A newer stream took over; a missing key (evicted) never closes the stream.
                if ($owner !== null && $owner !== $ownerToken) {
                    return;
                }
            }

            usleep((int) config('generation.stream.poll_ms') * 1000);
        }
    }

    /**
     * Sends stored events with seq > `$afterSeq` in batches; true once a final event was sent.
     *
     * @param  Closure(string): void  $write
     */
    private function sendStored(Generation $generation, int $afterSeq, Closure $write, int &$lastSeq): bool
    {
        $lastSeq = $afterSeq;
        $batch = (int) config('generation.stream.replay_batch');

        do {
            $events = GenerationStreamChunk::query()
                ->where('generation_id', $generation->id)
                ->where('seq', '>', $lastSeq)
                ->orderBy('seq')
                ->limit($batch)
                ->get(['seq', 'type', 'payload']);

            foreach ($events as $event) {
                $write($this->frame($event->seq, $event->type->value, $this->data($event->type, $event->payload)));
                $lastSeq = $event->seq;

                if ($event->type->isFinal()) {
                    return true;
                }
            }
        } while ($events->count() === $batch);

        return false;
    }

    /**
     * The final event of an ended generation: the stored one if it still exists, otherwise built
     * from the generation and content rows.
     *
     * @param  Closure(string): void  $write
     */
    private function sendFinal(Generation $generation, int $lastEventId, Closure $write): void
    {
        $stored = GenerationStreamChunk::query()
            ->where('generation_id', $generation->id)
            ->where('type', '!=', StreamEventType::Chunk->value)
            ->orderByDesc('seq')
            ->first(['seq', 'type', 'payload']);

        if ($stored !== null) {
            $write($this->frame(max($stored->seq, $lastEventId + 1), $stored->type->value, $this->data($stored->type, $stored->payload)));

            return;
        }

        $id = $lastEventId + 1;

        match ($generation->status) {
            GenerationStatus::Completed => $write($this->frame($id, 'done', $this->data(StreamEventType::Done, json_encode([
                'content_id' => Content::query()->where('generation_id', $generation->id)->value('id'),
            ], JSON_THROW_ON_ERROR)))),
            GenerationStatus::Incomplete => $write($this->frame($id, 'incomplete', ['reason' => 'max_tokens'])),
            GenerationStatus::Cancelled => $write($this->frame($id, 'cancelled', [
                'credit' => $generation->reservation()->value('status') === ReservationStatus::Finalized ? 'charged' : 'released',
            ])),
            GenerationStatus::Failed => $write($this->frame($id, 'error', GenerationEvents::errorPayload((string) ($generation->failure_code ?? 'provider_error')))),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function data(StreamEventType $type, ?string $payload): array
    {
        if ($type === StreamEventType::Chunk) {
            return ['text' => (string) $payload];
        }

        $data = (array) json_decode((string) $payload, true);

        if ($type === StreamEventType::Done) {
            $data['content_html'] = isset($data['content_id'])
                ? Content::query()->whereKey($data['content_id'])->value('content_html')
                : null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function frame(?int $id, string $event, array $data): string
    {
        $json = json_encode((object) $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return ($id !== null ? "id: {$id}\n" : '')."event: {$event}\ndata: {$json}\n\n";
    }
}
