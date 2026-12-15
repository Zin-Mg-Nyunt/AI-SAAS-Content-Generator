<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Stripe\HttpClient\ClientInterface;
use Throwable;

/** Stands in for Stripe's server; everything above the network is the real SDK. */
class FakeStripeServer implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<int|string, string>, params: array<string, mixed>}> */
    public array $requests = [];

    /** @var list<array{0: array<string, mixed>, 1: int}|Throwable> */
    public array $answers = [];

    public int $transactionLevel = 0;

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->requests[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];
        $this->transactionLevel = DB::transactionLevel();
        $answer = array_shift($this->answers) ?? throw new RuntimeException('Unexpected Stripe request');

        if ($answer instanceof Throwable) {
            throw $answer;
        }

        return [json_encode($answer[0]), $answer[1], []];
    }
}
