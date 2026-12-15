<?php

namespace App\Domain\Providers\Drivers;

use Closure;
use CurlHandle;
use CurlMultiHandle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * A response body that can wait without giving up (D-068). `read()` returns '' after `$pollSeconds`
 * without data and the connection stays open, so the caller can check for a cancel and its own
 * timeouts. Guzzle's streaming handler can't do this: its `read_timeout` ends the request, also
 * while the server is still thinking about its first byte.
 *
 * `handler()` is a Guzzle handler, so Laravel's HTTP client and `Http::fake()` work as usual.
 * It never follows a redirect itself: the API key header must not go anywhere else.
 */
final class CurlEventStream implements StreamInterface
{
    private CurlMultiHandle $multi;

    private ?CurlHandle $curl;

    private string $buffer = '';

    private bool $done = false;

    private ?string $error = null;

    private int $status = 0;

    private string $reason = '';

    /** @var array<string, list<string>> */
    private array $headers = [];

    private bool $headersDone = false;

    private function __construct(private RequestInterface $request, float $connectTimeout, float $totalTimeout, private float $pollSeconds)
    {
        $headers = ['Expect:'];

        foreach ($request->getHeaders() as $name => $values) {
            $headers[] = $name.': '.implode(', ', $values);
        }

        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_URL => (string) $request->getUri() ?: throw new RuntimeException('The request has no address.'),
            CURLOPT_CUSTOMREQUEST => $request->getMethod() ?: 'POST',
            CURLOPT_POSTFIELDS => (string) $request->getBody(),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($connectTimeout * 1000),
            CURLOPT_TIMEOUT_MS => (int) ($totalTimeout * 1000),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SUPPRESS_CONNECT_HEADERS => true,
            CURLOPT_HEADERFUNCTION => function (CurlHandle $curl, string $line): int {
                $this->header(trim($line));

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function (CurlHandle $curl, string $data): int {
                $this->buffer .= $data;

                return strlen($data);
            },
        ]);
        $this->multi = curl_multi_init();
        curl_multi_add_handle($this->multi, $this->curl);
    }

    /**
     * @param  Closure(): void  $onWaiting  called about every `$pollSeconds` until the headers arrive; may throw to give up
     * @return Closure(RequestInterface, array<string, mixed>): PromiseInterface
     */
    public static function handler(float $pollSeconds, Closure $onWaiting): Closure
    {
        return function (RequestInterface $request, array $options) use ($pollSeconds, $onWaiting): PromiseInterface {
            $stream = new self($request, (float) ($options['connect_timeout'] ?? 0), (float) ($options['timeout'] ?? 0), $pollSeconds);

            try {
                while (! $stream->headersDone) {
                    $stream->wait(fn (): bool => $stream->headersDone);

                    if ($stream->headersDone) {
                        break;
                    }

                    if ($stream->done) {
                        // Not the URL or the headers: they can hold a key.
                        return Create::rejectionFor(new ConnectException($stream->error ?? 'The server closed the connection without an answer', $request));
                    }

                    $onWaiting();
                }
            } finally {
                if (! $stream->headersDone) {
                    $stream->close();
                }
            }

            return Create::promiseFor(new Response($stream->status, $stream->headers, $stream, reason: $stream->reason));
        };
    }

    public function read(int $length): string
    {
        if ($this->buffer === '' && ! $this->done) {
            $this->wait($this->hasData(...));
        }

        // Data that arrived before a failure is still handed out first.
        $this->throwIfBroken();

        $chunk = substr($this->buffer, 0, $length);
        $this->buffer = substr($this->buffer, strlen($chunk));

        return $chunk;
    }

    private function hasData(): bool
    {
        return $this->buffer !== '';
    }

    private function throwIfBroken(): void
    {
        if ($this->buffer === '' && $this->error !== null) {
            throw new RuntimeException($this->error);
        }
    }

    public function eof(): bool
    {
        // A failure is reported by the next read, not mistaken for a normal end.
        return $this->done && $this->buffer === '' && $this->error === null;
    }

    public function close(): void
    {
        if ($this->curl !== null) {
            curl_multi_remove_handle($this->multi, $this->curl);
            $this->curl = null;
        }

        $this->done = true;
        $this->buffer = '';
        $this->error = null;
    }

    /** Runs the transfer until `$ready`, its end, or `$pollSeconds` have passed. */
    private function wait(Closure $ready): void
    {
        $deadline = hrtime(true) + (int) ($this->pollSeconds * 1e9);

        while (! $this->done) {
            curl_multi_exec($this->multi, $running);

            while ($message = curl_multi_info_read($this->multi)) {
                $this->done = true;

                if ($message['result'] !== CURLE_OK) {
                    $this->error = $message['result'] === CURLE_OPERATION_TIMEDOUT
                        ? 'The connection timed out'
                        : 'cURL error '.$message['result'].': '.curl_strerror($message['result']);
                }
            }

            $left = ($deadline - hrtime(true)) / 1e9;

            if ($ready() || $this->done || $left <= 0) {
                return;
            }

            // It can return early without data; -1 means it has nothing to watch yet.
            if (curl_multi_select($this->multi, min($left, 0.25)) === -1) {
                usleep(5_000);
            }
        }
    }

    private function header(string $line): void
    {
        if (preg_match('~^HTTP/\S+ (\d{3}) ?(.*)$~', $line, $match) === 1) {
            [$this->status, $this->reason, $this->headers] = [(int) $match[1], $match[2], []];
        } elseif ($line === '') {
            // 1xx answers are followed by the real one.
            $this->headersDone = $this->headersDone || $this->status >= 200;
        } elseif (! $this->headersDone && str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $this->headers[$name][] = trim($value);
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    public function getContents(): string
    {
        $contents = '';

        while (! $this->eof()) {
            $contents .= $this->read(8192);
        }

        return $contents;
    }

    public function __toString(): string
    {
        return $this->getContents();
    }

    public function detach()
    {
        $this->close();

        return null;
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function tell(): int
    {
        throw new RuntimeException('This stream has no position.');
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('This stream cannot be rewound.');
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('This stream is read-only.');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function getMetadata(?string $key = null)
    {
        return $key === null ? [] : null;
    }
}
