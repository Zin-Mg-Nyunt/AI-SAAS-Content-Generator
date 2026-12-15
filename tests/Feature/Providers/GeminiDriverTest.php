<?php

use App\Domain\Providers\Contracts\StreamSink;
use App\Domain\Providers\Data\GenerationPrompt;
use App\Domain\Providers\Data\ProviderModelConfig;
use App\Domain\Providers\Drivers\GeminiDriver;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\FinishKind;
use App\Domain\Providers\Exceptions\StreamStopped;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Response as PsrResponse;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function geminiConfig(array $overrides = []): ProviderModelConfig
{
    return new ProviderModelConfig(...array_merge([
        'providerModelId' => 1,
        'driver' => 'gemini',
        'modelId' => 'test-model',
        'apiKey' => 'fake-key-123',
        'baseUrl' => 'https://gemini.test/v1beta',
        'firstTokenTimeoutSeconds' => 15,
        'maxOutputTokens' => 16384,
        'thinkingLevel' => 'minimal',
    ], $overrides));
}

function prompt(?float $temperature = null): GenerationPrompt
{
    return new GenerationPrompt('System text', 'User topic', 'en', $temperature);
}

/** @param list<array<string, mixed>> $events */
function sse(array $events): string
{
    return implode('', array_map(fn (array $event) => 'data: '.json_encode($event)."\r\n\r\n", $events));
}

function textEvent(string $text, ?string $finish = null, bool $thought = false): array
{
    $candidate = ['content' => ['parts' => [array_filter(['text' => $text, 'thought' => $thought ?: null])]]];

    if ($finish !== null) {
        $candidate['finishReason'] = $finish;
    }

    return ['candidates' => [$candidate]];
}

function recordingSink(): StreamSink
{
    return new class implements StreamSink
    {
        public array $calls = [];

        public ?Closure $whileWaiting = null;

        public function onFirstToken(): void
        {
            $this->calls[] = 'first';
        }

        public function onText(string $delta): void
        {
            $this->calls[] = "text:{$delta}";
        }

        public function onUsage(int $in, int $out): void
        {
            $this->calls[] = "usage:{$in}:{$out}";
        }

        public function onWaiting(): void
        {
            $this->calls[] = 'waiting';

            if ($this->whileWaiting !== null) {
                ($this->whileWaiting)();
            }
        }
    };
}

/**
 * A response body that hands out the given chunks; '' simulates a read that waited `ai.timeouts.poll`
 * seconds with no data, and moves the clock on by `$secondsPerWait`.
 *
 * @param  list<string>  $chunks
 */
function scriptedStream(array $chunks, int $secondsPerWait, ?stdClass $state = null): FnStream
{
    $state ??= new stdClass;
    $state->closed = false;

    return FnStream::decorate(Utils::streamFor(''), [
        'eof' => function () use (&$chunks) {
            return $chunks === [];
        },
        'read' => function () use (&$chunks, $secondsPerWait) {
            $chunk = array_shift($chunks) ?? '';

            if ($chunk === '') {
                test()->travel($secondsPerWait)->seconds();
            }

            return $chunk;
        },
        'close' => function () use ($state) {
            $state->closed = true;
        },
    ]);
}

test('it posts one streaming request with the key in a header, not the URL', function () {
    Http::fake(['*' => Http::response(sse([textEvent('Hi', 'STOP')]))]);

    (new GeminiDriver)->stream(prompt(0.7), geminiConfig(), recordingSink());

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $body = $request->data();

        return $request->url() === 'https://gemini.test/v1beta/models/test-model:streamGenerateContent?alt=sse'
            && $request->hasHeader('x-goog-api-key', 'fake-key-123')
            && ! str_contains($request->url(), 'fake-key-123')
            && $body['systemInstruction']['parts'][0]['text'] === 'System text'
            && $body['contents'][0]['parts'][0]['text'] === 'User topic'
            && $body['generationConfig']['maxOutputTokens'] === 16384
            && $body['generationConfig']['temperature'] === 0.7
            && $body['generationConfig']['thinkingConfig']['thinkingLevel'] === 'MINIMAL';
    });
});

test('temperature and thinking are left out when not set', function () {
    Http::fake(['*' => Http::response(sse([textEvent('Hi', 'STOP')]))]);

    (new GeminiDriver)->stream(prompt(), geminiConfig(['thinkingLevel' => null]), recordingSink());

    Http::assertSent(fn (Request $request) => ! isset($request->data()['generationConfig']['temperature'])
        && ! isset($request->data()['generationConfig']['thinkingConfig']));
});

test('text streams to the sink in order, thoughts are skipped, and usage counts thinking tokens', function () {
    Http::fake(['*' => Http::response(sse([
        textEvent('thinking…', thought: true),
        textEvent('Hello'),
        textEvent(' world', 'STOP') + ['usageMetadata' => ['promptTokenCount' => 12, 'candidatesTokenCount' => 5, 'thoughtsTokenCount' => 3]],
    ]))]);
    $sink = recordingSink();

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), $sink);

    expect($sink->calls)->toBe(['first', 'text:Hello', 'text: world', 'usage:12:8'])
        ->and($result->text)->toBe('Hello world')
        ->and($result->finish)->toBe(FinishKind::Completed)
        ->and($result->rawFinishReason)->toBe('STOP')
        ->and($result->inputTokens)->toBe(12)
        ->and($result->outputTokens)->toBe(8)
        ->and($result->errorClass)->toBeNull()
        ->and($result->firstTokenMs)->not->toBeNull()
        ->and($result->providerWorked())->toBeTrue();
});

test('an event split across network chunks, even inside a Burmese character, is read whole', function () {
    $payload = sse([textEvent('မင်္ဂလာပါ', 'STOP')]);
    $cut = strpos($payload, 'မ') + 1;
    Http::fake(fn () => Create::promiseFor(new PsrResponse(200, [], scriptedStream([substr($payload, 0, $cut), substr($payload, $cut)], 1))));

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->text)->toBe('မင်္ဂလာပါ')->and($result->finish)->toBe(FinishKind::Completed);
});

test('MAX_TOKENS is Incomplete-worthy but the provider worked', function () {
    Http::fake(['*' => Http::response(sse([textEvent('Cut', 'MAX_TOKENS')]))]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->finish)->toBe(FinishKind::MaxTokens)
        ->and($result->errorClass)->toBeNull()
        ->and($result->providerWorked())->toBeTrue();
});

test('safety finish reasons and a blocked prompt are Blocked', function (array $events, string $code) {
    Http::fake(['*' => Http::response(sse($events))]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->finish)->toBe(FinishKind::Blocked)
        ->and($result->errorClass)->toBe(ErrorClass::Blocked)
        ->and($result->errorCode)->toBe($code)
        ->and($result->providerWorked())->toBeFalse();
})->with([
    'safety' => [[textEvent('', 'SAFETY')], 'content_blocked'],
    'prohibited' => [[textEvent('Part', 'PROHIBITED_CONTENT')], 'content_blocked'],
    'prompt blocked' => [[['promptFeedback' => ['blockReason' => 'SAFETY']]], 'prompt_blocked'],
]);

test('an unknown finish reason is a server error', function () {
    Http::fake(['*' => Http::response(sse([textEvent('x', 'MALFORMED_RESPONSE')]))]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->finish)->toBe(FinishKind::Error)->and($result->errorClass)->toBe(ErrorClass::Server);
});

test('a stream that ends without a final chunk is a mid-stream failure', function () {
    Http::fake(['*' => Http::response(sse([textEvent('Half')]))]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->finish)->toBe(FinishKind::Error)
        ->and($result->errorClass)->toBe(ErrorClass::Network)
        ->and($result->errorCode)->toBe('stream_ended_early')
        ->and($result->text)->toBe('Half');
});

test('an error inside the stream fails the call', function () {
    Http::fake(['*' => Http::response(sse([textEvent('Hi'), ['error' => ['code' => 503, 'message' => 'overloaded']]]))]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->errorClass)->toBe(ErrorClass::Server)->and($result->errorCode)->toBe('error_in_stream')
        ->and($result->providerMessage)->toBe('overloaded');
});

test('HTTP errors are classified', function (int $status, ErrorClass $class) {
    Http::fake(['*' => Http::response(['error' => ['code' => $status, 'message' => 'x']], $status)]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->errorClass)->toBe($class)
        ->and($result->httpStatus)->toBe($status)
        ->and($result->finish)->toBe(FinishKind::Error)
        ->and($result->errorCode)->toBe("http_{$status}");
})->with([
    [400, ErrorClass::InvalidRequest],
    [404, ErrorClass::InvalidRequest],
    [401, ErrorClass::Auth],
    [402, ErrorClass::Auth],
    [403, ErrorClass::Auth],
    [500, ErrorClass::Server],
    [503, ErrorClass::Server],
    [504, ErrorClass::Timeout],
]);

test('a 429 takes the retry hint from RetryInfo', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 429, 'status' => 'RESOURCE_EXHAUSTED', 'details' => [
        ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '12.5s'],
    ]]], 429)]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->errorClass)->toBe(ErrorClass::RateLimit)
        ->and($result->retryAfterSeconds)->toBe(13)
        ->and($result->dailyQuota)->toBeFalse();
});

test('a 429 takes the Retry-After header', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 429]], 429, ['Retry-After' => '7'])]);

    expect((new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink())->retryAfterSeconds)->toBe(7);
});

test('a 429 without a hint leaves the cooldown to the health service', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 429]], 429)]);

    expect((new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink())->retryAfterSeconds)->toBeNull();
});

test('a daily quota waits until midnight Pacific time', function (array $error) {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 20:00:00', 'America/Los_Angeles'));
    Http::fake(['*' => Http::response(['error' => $error], 429)]);

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->dailyQuota)->toBeTrue()
        ->and($result->errorCode)->toBe('daily_quota')
        ->and($result->retryAfterSeconds)->toBe(4 * 3600);
})->with([
    'quotaId' => [['code' => 429, 'details' => [['violations' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier']]]]]],
    'code' => [['code' => 'quota_exceeded', 'message' => 'x']],
]);

test('connection failures are network errors and connect timeouts are timeouts', function (string $message, ErrorClass $class, string $code) {
    Http::fake(fn () => throw new ConnectionException($message));

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->errorClass)->toBe($class)->and($result->errorCode)->toBe($code);
})->with([
    'network' => ['Could not resolve host', ErrorClass::Network, 'connection_failed'],
    'timeout' => ['Connection timed out after 5001 ms', ErrorClass::Timeout, 'connect_timeout'],
]);

test('no first token within the model timeout is a timeout, and the sink is polled while waiting', function () {
    $state = new stdClass;
    Http::fake(fn () => Create::promiseFor(new PsrResponse(200, [], scriptedStream(array_fill(0, 30, ''), 1, $state))));
    $sink = recordingSink();

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(['firstTokenTimeoutSeconds' => 15]), $sink);

    expect($result->errorClass)->toBe(ErrorClass::Timeout)
        ->and($result->errorCode)->toBe('first_token_timeout')
        ->and(count(array_keys($sink->calls, 'waiting')))->toBe(15)
        ->and($state->closed)->toBeTrue();
});

test('output that stalls longer than the idle timeout is a timeout', function () {
    $chunks = [sse([textEvent('Start')]), ...array_fill(0, 40, '')];
    Http::fake(fn () => Create::promiseFor(new PsrResponse(200, [], scriptedStream($chunks, 1))));

    $result = (new GeminiDriver)->stream(prompt(), geminiConfig(), recordingSink());

    expect($result->errorCode)->toBe('stream_idle_timeout')->and($result->text)->toBe('Start');
});

test('a sink that stops the stream closes the connection and the stop reaches the caller', function () {
    $state = new stdClass;
    Http::fake(fn () => Create::promiseFor(new PsrResponse(200, [], scriptedStream(['', '', ''], 1, $state))));
    $sink = recordingSink();
    $sink->whileWaiting = fn () => throw new StreamStopped('cancelled');

    expect(fn () => (new GeminiDriver)->stream(prompt(), geminiConfig(), $sink))->toThrow(StreamStopped::class)
        ->and($state->closed)->toBeTrue();
});

test('test connection sends one tiny call and reports success', function () {
    Http::fake(['*' => Http::response(sse([textEvent('OK', 'STOP')]))]);

    $result = (new GeminiDriver)->testConnection(geminiConfig());

    expect($result->ok)->toBeTrue();
    Http::assertSent(fn (Request $request) => $request->data()['generationConfig']['maxOutputTokens'] === 16);
});

test('test connection reports the error class', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 403]], 403)]);
    $failed = (new GeminiDriver)->testConnection(geminiConfig());

    expect($failed->ok)->toBeFalse()->and($failed->errorClass)->toBe(ErrorClass::Auth)->and($failed->httpStatus)->toBe(403);
});
