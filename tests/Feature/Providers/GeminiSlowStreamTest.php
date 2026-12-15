<?php

use App\Domain\Providers\Contracts\StreamSink;
use App\Domain\Providers\Data\GenerationPrompt;
use App\Domain\Providers\Data\ProviderModelConfig;
use App\Domain\Providers\Drivers\GeminiDriver;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\FinishKind;
use App\Domain\Providers\Exceptions\StreamStopped;
use Illuminate\Support\Facades\Process;

/*
 * Real HTTP against a local PHP server: Http::fake() can't show how the connection behaves while the
 * provider is silent for longer than `ai.timeouts.poll` (D-068).
 */
beforeEach(function () {
    $this->port = random_int(20000, 60000);
    $this->server = Process::env(['PHP_CLI_SERVER_WORKERS' => '2'])->start([PHP_BINARY, '-S', "127.0.0.1:{$this->port}", base_path('tests/Support/slow-gemini.php')]);
    $ready = false;

    foreach (range(1, 100) as $ignored) {
        if (@file_get_contents("http://127.0.0.1:{$this->port}/ping") === 'ok') {
            $ready = true;
            break;
        }
        usleep(50_000);
    }

    expect($ready)->toBeTrue();
    config(['ai.timeouts.poll' => 0.1]);
});

afterEach(fn () => $this->server->stop(1));

function slowConfig(string $model, int $port, int $firstToken = 5): ProviderModelConfig
{
    return new ProviderModelConfig(1, 'gemini', $model, 'fake-key', "http://127.0.0.1:{$port}", $firstToken, 100, null);
}

function countingSink(?int $stopAfter = null): StreamSink
{
    return new class($stopAfter) implements StreamSink
    {
        public int $waits = 0;

        public function __construct(private ?int $stopAfter) {}

        public function onFirstToken(): void {}

        public function onText(string $delta): void {}

        public function onUsage(int $in, int $out): void {}

        public function onWaiting(): void
        {
            if (++$this->waits === $this->stopAfter) {
                throw new StreamStopped;
            }
        }
    };
}

test('silence longer than the poll interval does not end the call', function (string $model) {
    $sink = countingSink();

    $result = (new GeminiDriver)->stream(new GenerationPrompt('s', 'u', 'en'), slowConfig($model, $this->port), $sink);

    expect($result->errorCode)->toBeNull()
        ->and($result->finish)->toBe(FinishKind::Completed)
        ->and($result->text)->toBe('Hello world')
        ->and($sink->waits)->toBeGreaterThanOrEqual(3);
})->with(['before the headers' => 'late-start', 'between two chunks' => 'pause']);

test('a cancel is noticed while the provider has not answered yet', function () {
    $started = hrtime(true);

    expect(fn () => (new GeminiDriver)->stream(new GenerationPrompt('s', 'u', 'en'), slowConfig('silent', $this->port), countingSink(stopAfter: 2)))
        ->toThrow(StreamStopped::class);
    expect((hrtime(true) - $started) / 1e9)->toBeLessThan(1.5);
});

test('a provider that stays silent ends at the first-token timeout', function () {
    $result = (new GeminiDriver)->stream(new GenerationPrompt('s', 'u', 'en'), slowConfig('silent', $this->port, firstToken: 1), countingSink());

    expect($result->errorClass)->toBe(ErrorClass::Timeout)
        ->and($result->errorCode)->toBe('first_token_timeout')
        ->and($result->totalMs)->toBeLessThan(2000);
});

test('an error answer keeps its status, body and headers', function () {
    $result = (new GeminiDriver)->stream(new GenerationPrompt('s', 'u', 'en'), slowConfig('refuse', $this->port), countingSink());

    expect($result->errorClass)->toBe(ErrorClass::RateLimit)
        ->and($result->httpStatus)->toBe(429)
        ->and($result->retryAfterSeconds)->toBe(7);
});

test('a redirect is not followed, so the key stays with the provider', function () {
    $result = (new GeminiDriver)->stream(new GenerationPrompt('s', 'u', 'en'), slowConfig('redirect', $this->port), countingSink());

    expect($result->httpStatus)->toBe(302)->and($result->finish)->toBe(FinishKind::Error);
});

test('a server that cannot be reached is a network error', function () {
    $result = (new GeminiDriver)->stream(new GenerationPrompt('s', 'u', 'en'), slowConfig('x', 1), countingSink());

    expect($result->errorClass)->toBe(ErrorClass::Network)->and($result->errorCode)->toBe('connection_failed');
});
