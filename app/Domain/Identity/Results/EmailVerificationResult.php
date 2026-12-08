<?php

namespace App\Domain\Identity\Results;

use App\Domain\Billing\Enums\SignupBonusOutcome;
use Inertia\Inertia;

final readonly class EmailVerificationResult
{
    public function __construct(
        public bool $newlyVerified,
        public SignupBonusOutcome $bonus,
        public int $credits = 0,
    ) {}

    /**
     * The dashboard toast and the `verification` flash the Bonus card reads (HLD B1.1, U1).
     */
    public function flash(): void
    {
        if ($this->bonus === SignupBonusOutcome::Granted) {
            Inertia::flash('verification', 'bonus-granted');
            Inertia::flash('toast', ['type' => 'success', 'message' => "Email verified. {$this->credits} credits added"]);
        } elseif ($this->bonus === SignupBonusOutcome::Unavailable) {
            Inertia::flash('verification', 'bonus-unavailable');
            Inertia::flash('toast', ['type' => 'info', 'message' => "Email verified. The signup bonus isn't available for this email address."]);
        } elseif ($this->newlyVerified) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Email verified.']);
        }
    }
}
