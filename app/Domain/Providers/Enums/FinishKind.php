<?php

namespace App\Domain\Providers\Enums;

/** How a call ended, independent of the provider (HLD C4.2, B2.2). */
enum FinishKind: string
{
    case Completed = 'completed';
    case MaxTokens = 'max_tokens';
    case Blocked = 'blocked';
    case Error = 'error';
}
