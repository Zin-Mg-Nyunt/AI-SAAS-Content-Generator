<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\BonusEmailHasher;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\SignupBonusOutcome;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Results\EmailVerificationResult;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;

/**
 * Marks the email verified and grants the signup bonus in ONE transaction (HLD B1.1, F-Q1,
 * D-042): lock the user row, then the wallet; set email_verified_at; if no bonus was granted
 * yet, INSERT IGNORE the email hash; a new hash grants the bonus, an existing one marks the
 * account not eligible. Any error rolls back everything, hash included. Safe to repeat
 * (link clicked twice, two tabs): the second call finds the bonus already granted.
 * Used by the verify link, password reset and a new Google account; inside a caller's
 * transaction it joins it. The Verified event fires after the outermost commit.
 */
class VerifyEmailAddress
{
    public function __construct(
        private CreditLedger $ledger,
        private SettingsRepository $settings,
        private BonusEmailHasher $hasher,
    ) {}

    public function handle(User $user): EmailVerificationResult
    {
        $result = DB::transaction(function () use ($user): EmailVerificationResult {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            Wallet::query()->whereKey($locked->getKey())->lockForUpdate()->firstOrFail();

            $newlyVerified = ! $locked->hasVerifiedEmail();

            if ($newlyVerified) {
                $locked->forceFill(['email_verified_at' => now()])->save();
            }

            [$bonus, $credits] = $this->signupBonus($locked);

            return new EmailVerificationResult($newlyVerified, $bonus, $credits);
        });

        $user->refresh();

        if ($result->newlyVerified) {
            DB::afterCommit(fn () => event(new Verified($user)));
        }

        return $result;
    }

    /**
     * @return array{SignupBonusOutcome, int}
     */
    private function signupBonus(User $user): array
    {
        if ($user->signup_bonus_granted_at !== null || $user->isSuperAdmin() || $user->status !== UserStatus::Active) {
            return [SignupBonusOutcome::NotOffered, 0];
        }

        if (! $user->signup_bonus_eligible) {
            return [SignupBonusOutcome::Unavailable, 0];
        }

        $amount = (int) $this->settings->group('credits')['signup_bonus'];

        if ($amount <= 0) {
            return [SignupBonusOutcome::NotOffered, 0];
        }

        $inserted = DB::table('bonus_email_hashes')->insertOrIgnore([
            'email_hash' => $this->hasher->hash($user->email),
            'created_at' => now(),
        ]);

        if ($inserted !== 1) {
            $user->forceFill(['signup_bonus_eligible' => false])->save();

            return [SignupBonusOutcome::Unavailable, 0];
        }

        $this->ledger->grant($user, $amount);
        $user->forceFill(['signup_bonus_granted_at' => now()])->save();

        return [SignupBonusOutcome::Granted, $amount];
    }
}
