<?php

namespace App\Domain\Identity\Results;

use App\Models\User;

/** The outcome of a confirmed email change. `verification` is set only when it also verified the account. */
final readonly class EmailChangeResult
{
    public function __construct(
        public User $user,
        public string $oldEmail,
        public ?EmailVerificationResult $verification,
    ) {}
}
