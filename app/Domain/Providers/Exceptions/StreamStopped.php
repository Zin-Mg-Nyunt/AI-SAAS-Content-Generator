<?php

namespace App\Domain\Providers\Exceptions;

use RuntimeException;

/** Thrown by a StreamSink to end a call early (a cancel); the driver closes the stream and rethrows. */
class StreamStopped extends RuntimeException {}
