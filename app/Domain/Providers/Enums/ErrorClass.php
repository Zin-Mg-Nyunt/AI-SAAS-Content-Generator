<?php

namespace App\Domain\Providers\Enums;

/** How a failed call is classified (HLD C4.2, C4.4); decides health and the user outcome. */
enum ErrorClass: string
{
    case RateLimit = 'rate_limit';
    case Timeout = 'timeout';
    case Server = 'server';
    case Auth = 'auth';
    case InvalidRequest = 'invalid_request';
    case Blocked = 'blocked';
    case Network = 'network';

    /** Whether the failure counts toward marking the model unhealthy (HLD C4.4 table). */
    public function countsAsFailure(): bool
    {
        return match ($this) {
            self::Timeout, self::Server, self::Auth, self::Network => true,
            self::RateLimit, self::InvalidRequest, self::Blocked => false,
        };
    }
}
