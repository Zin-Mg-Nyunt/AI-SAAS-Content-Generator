<?php

namespace App\Domain\Providers\Drivers;

use App\Domain\Providers\Contracts\AiProviderDriver;
use App\Domain\Providers\Contracts\StreamSink;
use App\Domain\Providers\Data\GenerationPrompt;
use App\Domain\Providers\Data\ProviderModelConfig;
use App\Domain\Providers\Data\ProviderResult;
use App\Domain\Providers\Data\TestResult;
use App\Domain\Providers\Enums\ErrorClass;
use App\Domain\Providers\Enums\FinishKind;
use App\Domain\Providers\Exceptions\FirstTokenTimeout;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * Google Gemini over REST `streamGenerateContent?alt=sse` (HLD C4.2, D-046). One HTTP call per
 * `stream()`, never retried (G-30). The key goes in the `x-goog-api-key` header, never in the URL,
 * so it can't reach access logs. Thought parts are never passed on. The read wakes up every
 * `ai.timeouts.poll` seconds to enforce the first-token, idle and total timeouts and to let the sink
 * check for a cancel.
 */
class GeminiDriver implements AiProviderDriver
{
    /** Gemini finish reasons that mean the content was refused (HLD B2.2: Failed, code `blocked`). */
    private const array BLOCKED_REASONS = [
        'SAFETY', 'RECITATION', 'LANGUAGE', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII',
        'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'IMAGE_RECITATION',
    ];

    private const int TEST_MAX_OUTPUT_TOKENS = 16;

    public function stream(GenerationPrompt $prompt, ProviderModelConfig $model, StreamSink $sink): ProviderResult
    {
        return $this->call($prompt, $model, $sink, $model->maxOutputTokens);
    }

    public function testConnection(ProviderModelConfig $model): TestResult
    {
        $result = $this->call(
            new GenerationPrompt('This is a connection test.', 'Reply with the single word OK.', 'en'),
            $model,
            new NullSink,
            self::TEST_MAX_OUTPUT_TOKENS,
        );

        return new TestResult(
            ok: $result->providerWorked(),
            latencyMs: $result->totalMs,
            errorClass: $result->errorClass,
            errorCode: $result->errorCode,
            httpStatus: $result->httpStatus,
        );
    }

    public function classifyError(Throwable|Response $error): ErrorClass
    {
        if ($error instanceof RequestException) {
            $error = $error->response;
        }

        if ($error instanceof Response) {
            return match (true) {
                $error->status() === 429 => ErrorClass::RateLimit,
                in_array($error->status(), [401, 402, 403], true) => ErrorClass::Auth,
                in_array($error->status(), [408, 504], true) => ErrorClass::Timeout,
                $error->status() >= 500 => ErrorClass::Server,
                default => ErrorClass::InvalidRequest,
            };
        }

        if ($error instanceof ConnectionException && str_contains(strtolower($error->getMessage()), 'timed out')) {
            return ErrorClass::Timeout;
        }

        return ErrorClass::Network;
    }

    private function call(GenerationPrompt $prompt, ProviderModelConfig $model, StreamSink $sink, int $maxOutputTokens): ProviderResult
    {
        $started = $this->nowMs();

        // Gemini often sends nothing at all, not even headers, until its first token is ready.
        $whileWaiting = function () use ($sink, $model, $started): void {
            if ($this->nowMs() - $started >= $model->firstTokenTimeoutSeconds * 1000) {
                throw new FirstTokenTimeout;
            }

            $sink->onWaiting();
        };

        try {
            $response = Http::setHandler(CurlEventStream::handler((float) config('ai.timeouts.poll'), $whileWaiting))
                ->withHeaders(['x-goog-api-key' => $model->apiKey()])
                ->acceptJson()
                ->connectTimeout((int) config('ai.timeouts.connect'))
                ->timeout((int) config('ai.timeouts.total'))
                ->withoutRedirecting()
                ->withOptions(['stream' => true])
                ->post("{$model->baseUrl}/models/{$model->modelId}:streamGenerateContent?alt=sse", $this->body($prompt, $model, $maxOutputTokens));
        } catch (FirstTokenTimeout) {
            return ProviderResult::failed(ErrorClass::Timeout, 'first_token_timeout', $this->nowMs() - $started);
        } catch (ConnectionException $exception) {
            $class = $this->classifyError($exception);

            return ProviderResult::failed($class, $class === ErrorClass::Timeout ? 'connect_timeout' : 'connection_failed', $this->nowMs() - $started);
        }

        if (! $response->successful()) {
            return $this->httpFailure($response, $started);
        }

        $body = $response->toPsrResponse()->getBody();

        try {
            return $this->consume($body, $model, $sink, $started);
        } finally {
            $body->close();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function body(GenerationPrompt $prompt, ProviderModelConfig $model, int $maxOutputTokens): array
    {
        $generationConfig = ['maxOutputTokens' => $maxOutputTokens];

        if ($prompt->temperature !== null) {
            $generationConfig['temperature'] = $prompt->temperature;
        }

        if ($model->thinkingLevel !== null) {
            $generationConfig['thinkingConfig'] = ['thinkingLevel' => strtoupper($model->thinkingLevel)];
        }

        return [
            'systemInstruction' => ['parts' => [['text' => $prompt->systemText]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt->userText]]]],
            'generationConfig' => $generationConfig,
        ];
    }

    private function consume(StreamInterface $body, ProviderModelConfig $model, StreamSink $sink, int $started): ProviderResult
    {
        $buffer = new SseBuffer;
        $text = '';
        $firstTokenMs = null;
        $lastDataAt = $started;
        $finishReason = null;
        $blockReason = null;
        $usage = null;

        while (true) {
            $now = $this->nowMs();
            $timeout = match (true) {
                $firstTokenMs === null && $now - $started >= $model->firstTokenTimeoutSeconds * 1000 => 'first_token_timeout',
                $firstTokenMs !== null && $now - $lastDataAt >= (int) config('ai.timeouts.stream_idle') * 1000 => 'stream_idle_timeout',
                $now - $started >= (int) config('ai.timeouts.total') * 1000 => 'total_timeout',
                default => null,
            };

            if ($timeout !== null) {
                return ProviderResult::failed(ErrorClass::Timeout, $timeout, $now - $started, $text, $firstTokenMs);
            }

            if ($body->eof()) {
                break;
            }

            try {
                $chunk = $body->read(8192);
            } catch (Throwable) {
                return ProviderResult::failed(ErrorClass::Network, 'stream_read_failed', $this->nowMs() - $started, $text, $firstTokenMs);
            }

            if ($chunk === '') {
                $sink->onWaiting();

                continue;
            }

            $lastDataAt = $this->nowMs();

            foreach ($buffer->push($chunk) as $payload) {
                $failure = $this->handleEvent($payload, $sink, $text, $firstTokenMs, $finishReason, $blockReason, $usage, $started);

                if ($failure !== null) {
                    return $failure;
                }
            }
        }

        foreach ($buffer->flush() as $payload) {
            $failure = $this->handleEvent($payload, $sink, $text, $firstTokenMs, $finishReason, $blockReason, $usage, $started);

            if ($failure !== null) {
                return $failure;
            }
        }

        return $this->finish($sink, $text, $firstTokenMs, $finishReason, $blockReason, $usage, $started);
    }

    /**
     * @param  array<mixed>|null  $usage
     */
    private function handleEvent(
        string $payload,
        StreamSink $sink,
        string &$text,
        ?int &$firstTokenMs,
        ?string &$finishReason,
        ?string &$blockReason,
        ?array &$usage,
        int $started,
    ): ?ProviderResult {
        $event = json_decode($payload, true);

        if (! is_array($event)) {
            return ProviderResult::failed(ErrorClass::Network, 'malformed_event', $this->nowMs() - $started, $text, $firstTokenMs);
        }

        if (isset($event['error'])) {
            $status = is_int($event['error']['code'] ?? null) ? $event['error']['code'] : 500;
            $class = $status === 429 ? ErrorClass::RateLimit : ($status >= 500 ? ErrorClass::Server : ErrorClass::InvalidRequest);

            return ProviderResult::failed($class, 'error_in_stream', $this->nowMs() - $started, $text, $firstTokenMs, $status, providerMessage: $this->errorMessage($event['error']));
        }

        $blockReason = $event['promptFeedback']['blockReason'] ?? $blockReason;
        $usage = is_array($event['usageMetadata'] ?? null) ? $event['usageMetadata'] : $usage;
        $candidate = $event['candidates'][0] ?? null;

        if (! is_array($candidate)) {
            return null;
        }

        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (($part['thought'] ?? false) === true || ! is_string($part['text'] ?? null) || $part['text'] === '') {
                continue;
            }

            if ($firstTokenMs === null) {
                $firstTokenMs = $this->nowMs() - $started;
                $sink->onFirstToken();
            }

            $sink->onText($part['text']);
            $text .= $part['text'];
        }

        if (is_string($candidate['finishReason'] ?? null)) {
            $finishReason = $candidate['finishReason'];
        }

        return null;
    }

    /**
     * @param  array<mixed>|null  $usage
     */
    private function finish(StreamSink $sink, string $text, ?int $firstTokenMs, ?string $finishReason, ?string $blockReason, ?array $usage, int $started): ProviderResult
    {
        $totalMs = $this->nowMs() - $started;
        $inputTokens = isset($usage['promptTokenCount']) ? (int) $usage['promptTokenCount'] : null;
        $outputTokens = isset($usage['candidatesTokenCount']) || isset($usage['thoughtsTokenCount'])
            ? (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0)
            : null;

        if ($inputTokens !== null || $outputTokens !== null) {
            $sink->onUsage($inputTokens ?? 0, $outputTokens ?? 0);
        }

        if ($blockReason !== null && $finishReason === null) {
            return new ProviderResult($text, FinishKind::Blocked, $blockReason, $inputTokens, $outputTokens, $firstTokenMs, $totalMs, ErrorClass::Blocked, errorCode: 'prompt_blocked');
        }

        if ($finishReason === null) {
            // The connection ended without a final chunk: a mid-stream failure (HLD C4.4).
            return ProviderResult::failed(ErrorClass::Network, 'stream_ended_early', $totalMs, $text, $firstTokenMs);
        }

        [$finish, $class, $code] = match (true) {
            $finishReason === 'STOP' => [FinishKind::Completed, null, null],
            $finishReason === 'MAX_TOKENS' => [FinishKind::MaxTokens, null, null],
            in_array($finishReason, self::BLOCKED_REASONS, true) => [FinishKind::Blocked, ErrorClass::Blocked, 'content_blocked'],
            default => [FinishKind::Error, ErrorClass::Server, 'unexpected_finish'],
        };

        return new ProviderResult($text, $finish, $finishReason, $inputTokens, $outputTokens, $firstTokenMs, $totalMs, $class, errorCode: $code);
    }

    private function httpFailure(Response $response, int $started): ProviderResult
    {
        $class = $this->classifyError($response);
        $error = $response->json('error');
        $error = is_array($error) ? $error : [];
        $daily = $class === ErrorClass::RateLimit && $this->isDailyQuota($error);

        return ProviderResult::failed(
            class: $class,
            errorCode: $daily ? 'daily_quota' : 'http_'.$response->status(),
            totalMs: $this->nowMs() - $started,
            httpStatus: $response->status(),
            retryAfterSeconds: $class === ErrorClass::RateLimit ? ($daily ? $this->secondsToQuotaReset() : $this->retryHint($response, $error)) : null,
            dailyQuota: $daily,
            providerMessage: $this->errorMessage($error),
        );
    }

    /** Google's own explanation, e.g. "This model is currently experiencing high demand." */
    private function errorMessage(mixed $error): ?string
    {
        $message = is_array($error) ? ($error['message'] ?? null) : null;

        return is_string($message) && trim($message) !== '' ? trim($message) : null;
    }

    /**
     * @param  array<string, mixed>  $error
     */
    private function isDailyQuota(array $error): bool
    {
        if (($error['code'] ?? null) === 'quota_exceeded') {
            return true;
        }

        foreach ((array) ($error['details'] ?? []) as $detail) {
            foreach ((array) ($detail['violations'] ?? []) as $violation) {
                if (str_contains((string) ($violation['quotaId'] ?? ''), 'PerDay')) {
                    return true;
                }
            }
        }

        return (bool) preg_match('/per day|daily/i', (string) ($error['message'] ?? ''));
    }

    /**
     * Retry-After header, or Google's RetryInfo detail ("retryDelay": "12s" or "12.5s").
     *
     * @param  array<string, mixed>  $error
     */
    private function retryHint(Response $response, array $error): ?int
    {
        $header = $response->header('Retry-After');

        if (is_numeric($header)) {
            return max(1, (int) ceil((float) $header));
        }

        foreach ((array) ($error['details'] ?? []) as $detail) {
            if (preg_match('/^(\d+(?:\.\d+)?)s$/', (string) ($detail['retryDelay'] ?? ''), $matches)) {
                return max(1, (int) ceil((float) $matches[1]));
            }
        }

        return null;
    }

    private function secondsToQuotaReset(): int
    {
        $now = now((string) config('ai.quota_day_timezone'));

        return max(1, (int) $now->diffInSeconds($now->copy()->addDay()->startOfDay()));
    }

    private function nowMs(): int
    {
        return (int) now()->getPreciseTimestamp(3);
    }
}
