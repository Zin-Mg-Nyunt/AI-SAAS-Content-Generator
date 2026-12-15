<?php

namespace App\Domain\Support\Events;

use App\Domain\Admin\Models\ErrorLog;

/** A critical error was written to error_logs, new or repeated (HLD C7.5). */
final readonly class CriticalErrorRecorded
{
    public function __construct(public ErrorLog $error) {}
}
