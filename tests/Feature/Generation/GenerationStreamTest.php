<?php

use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Enums\StreamEventType;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Streaming\GenerationStream;
use Illuminate\Support\Facades\Cache;

/** @return list<array{id: ?int, event: string, data: array<string, mixed>}> */
function streamFrames(string $generationId, int $lastEventId = 0): array
{
    $frames = [];

    app(GenerationStream::class)->run($generationId, $lastEventId, function (string $frame) use (&$frames) {
        $frames[] = $frame;
    });

    return collect($frames)
        ->filter(fn (string $frame) => str_contains($frame, 'event: '))
        ->map(function (string $frame) {
            preg_match('/^id: (\d+)$/m', $frame, $id);
            preg_match('/^event: (\w+)$/m', $frame, $event);
            preg_match('/^data: (.*)$/m', $frame, $data);

            return ['id' => isset($id[1]) ? (int) $id[1] : null, 'event' => $event[1], 'data' => json_decode($data[1], true)];
        })
        ->values()
        ->all();
}

/** @param list<array{StreamEventType, string|array<string, mixed>}> $events */
function withEvents(Generation $generation, array $events): Generation
{
    foreach ($events as [$type, $payload]) {
        app(GenerationEvents::class)->append($generation, $type, $payload);
    }

    return $generation;
}

beforeEach(fn () => config(['generation.stream.max_connection_seconds' => 0, 'generation.stream.poll_ms' => 1]));

test('a queued generation gets a queued event and the stream closes', function () {
    expect(streamFrames(Generation::factory()->create()->id))->toBe([['id' => null, 'event' => 'queued', 'data' => []]]);
});

test('an expired generation closes at once', function () {
    expect(streamFrames(Generation::factory()->ended(GenerationStatus::Expired)->create()->id))->toBe([]);
});

test('a streaming generation replays every event, then hands over with a reconnect at the length limit', function () {
    $generation = withEvents(Generation::factory()->streaming()->create(), [
        [StreamEventType::Chunk, 'Hello'], [StreamEventType::Chunk, ' မင်္ဂလာပါ'],
    ]);

    expect(streamFrames($generation->id))->toBe([
        ['id' => 1, 'event' => 'chunk', 'data' => ['text' => 'Hello']],
        ['id' => 2, 'event' => 'chunk', 'data' => ['text' => ' မင်္ဂလာပါ']],
        ['id' => null, 'event' => 'reconnect', 'data' => []],
    ])->and(collect(streamFrames($generation->id, 1))->pluck('id')->all())->toBe([2, null]);
});

test('a completed generation replays from the start and ends with done carrying the content html', function () {
    $content = Content::factory()->create(['content_html' => '<p>Hi</p>']);
    withEvents($content->generation, [[StreamEventType::Chunk, 'Hi'], [StreamEventType::Done, ['content_id' => $content->id]]]);

    expect(streamFrames($content->generation_id))->toBe([
        ['id' => 1, 'event' => 'chunk', 'data' => ['text' => 'Hi']],
        ['id' => 2, 'event' => 'done', 'data' => ['content_id' => $content->id, 'content_html' => '<p>Hi</p>']],
    ]);
});

test('after the replay window a completed generation sends only done, built from the database', function () {
    $content = Content::factory()->create(['content_html' => '<p>Saved</p>']);
    $content->generation->forceFill(['ended_at' => now()->subMinutes(11)])->save();

    expect(streamFrames($content->generation_id))->toBe([
        ['id' => 1, 'event' => 'done', 'data' => ['content_id' => $content->id, 'content_html' => '<p>Saved</p>']],
    ]);
});

test('Failed and Incomplete send no text after a refresh, but the rest of it on a reconnect', function (GenerationStatus $status, StreamEventType $final, array $payload) {
    $generation = withEvents(Generation::factory()->ended($status)->create(), [
        [StreamEventType::Chunk, 'One'], [StreamEventType::Chunk, 'Two'], [$final, $payload],
    ]);

    expect(streamFrames($generation->id))->toBe([['id' => 3, 'event' => $final->value, 'data' => $payload]])
        ->and(streamFrames($generation->id, 1))->toBe([
            ['id' => 2, 'event' => 'chunk', 'data' => ['text' => 'Two']],
            ['id' => 3, 'event' => $final->value, 'data' => $payload],
        ]);
})->with([
    'failed' => [GenerationStatus::Failed, StreamEventType::Error, GenerationEvents::errorPayload('interrupted')],
    'incomplete' => [GenerationStatus::Incomplete, StreamEventType::Incomplete, ['reason' => 'max_tokens']],
]);

test('a cancelled generation sends only its final event, never the partial text', function () {
    $generation = withEvents(Generation::factory()->ended(GenerationStatus::Cancelled)->create(), [
        [StreamEventType::Chunk, 'Partial'], [StreamEventType::Cancelled, ['credit' => 'charged']],
    ]);

    expect(streamFrames($generation->id, 1))->toBe([['id' => 2, 'event' => 'cancelled', 'data' => ['credit' => 'charged']]]);
});

test('a failed generation whose events were purged still gets its error event', function () {
    $generation = Generation::factory()->ended(GenerationStatus::Failed)->create(['failure_code' => 'blocked', 'ended_at' => now()->subHour()]);

    expect(streamFrames($generation->id, 4))->toBe([['id' => 5, 'event' => 'error', 'data' => GenerationEvents::errorPayload('blocked')]]);
});

test('the stream endpoint sends SSE headers, a retry hint and resumes after the larger last event id', function () {
    $generation = withEvents(Generation::factory()->ended(GenerationStatus::Incomplete)->create(), [
        [StreamEventType::Chunk, 'One'], [StreamEventType::Chunk, 'Two'], [StreamEventType::Incomplete, ['reason' => 'max_tokens']],
    ]);

    $response = $this->actingAs($generation->user)
        ->withHeader('Last-Event-ID', '1')
        ->get(route('generations.stream', ['generation' => $generation->id, 'last_event_id' => 2]));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('text/event-stream')
        ->and($response->headers->get('X-Accel-Buffering'))->toBe('no')
        ->and($response->streamedContent())->toBe("retry: 2000\n\nid: 3\nevent: incomplete\ndata: {\"reason\":\"max_tokens\"}\n\n");
});

test('a newer stream takes over: the older live stream closes without a reconnect frame', function () {
    config(['generation.stream.max_connection_seconds' => 30, 'generation.stream.owner_check_ms' => 0]);
    $generation = withEvents(Generation::factory()->streaming()->create(), [[StreamEventType::Chunk, 'Hello']]);
    $frames = [];
    $startedAt = microtime(true);

    app(GenerationStream::class)->run($generation->id, 0, function (string $frame) use (&$frames, $generation) {
        $frames[] = $frame;

        if (str_contains($frame, 'event: chunk')) {
            Cache::put(GenerationStream::ownerKey($generation->id), 'newer-stream-token', 60);
        }
    });

    expect(microtime(true) - $startedAt)->toBeLessThan(5)
        ->and(collect($frames)->filter(fn (string $frame) => str_contains($frame, 'event: '))->count())->toBe(1)
        ->and(implode('', $frames))->not->toContain('event: reconnect');
});

test('a stream whose owner key is missing keeps streaming until its length limit', function () {
    $generation = withEvents(Generation::factory()->streaming()->create(), [[StreamEventType::Chunk, 'Hello']]);

    expect(collect(streamFrames($generation->id))->pluck('event')->all())->toBe(['chunk', 'reconnect'])
        ->and(Cache::get(GenerationStream::ownerKey($generation->id)))->toBeString();
});

test('stream opens have their own limit of 10 a minute with a JSON 429', function () {
    $generation = Generation::factory()->ended(GenerationStatus::Expired)->create();

    foreach (range(1, 10) as $ignored) {
        $this->actingAs($generation->user)->get(route('generations.stream', $generation->id))->assertOk();
    }

    $this->actingAs($generation->user)->get(route('generations.stream', $generation->id))
        ->assertTooManyRequests()
        ->assertJson(['code' => 'rate_limited']);
});
