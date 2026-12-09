<?php

namespace App\Domain\Providers\Drivers;

use App\Domain\Providers\Contracts\StreamSink;

/** A sink that ignores everything, for Test Connection. */
final class NullSink implements StreamSink
{
    public function onFirstToken(): void {}

    public function onText(string $delta): void {}

    public function onUsage(int $in, int $out): void {}

    public function onWaiting(): void {}
}
