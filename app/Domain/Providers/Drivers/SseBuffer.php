<?php

namespace App\Domain\Providers\Drivers;

/**
 * Splits a Server-Sent Events byte stream into the `data:` payload of each complete event. Network
 * chunks may end anywhere, even inside a UTF-8 character; only complete events are returned.
 */
final class SseBuffer
{
    private string $buffer = '';

    /**
     * @return list<string>
     */
    public function push(string $chunk): array
    {
        $this->buffer .= str_replace("\r\n", "\n", $chunk);
        $payloads = [];

        while (($end = strpos($this->buffer, "\n\n")) !== false) {
            $payload = $this->dataOf(substr($this->buffer, 0, $end));
            $this->buffer = substr($this->buffer, $end + 2);

            if ($payload !== null) {
                $payloads[] = $payload;
            }
        }

        return $payloads;
    }

    /**
     * The last event, when the stream ends without a blank line after it.
     *
     * @return list<string>
     */
    public function flush(): array
    {
        $payload = $this->dataOf($this->buffer);
        $this->buffer = '';

        return $payload === null ? [] : [$payload];
    }

    private function dataOf(string $event): ?string
    {
        $lines = [];

        foreach (explode("\n", $event) as $line) {
            if (str_starts_with($line, 'data:')) {
                $lines[] = ltrim(substr($line, 5), ' ');
            }
        }

        return $lines === [] ? null : implode("\n", $lines);
    }
}
