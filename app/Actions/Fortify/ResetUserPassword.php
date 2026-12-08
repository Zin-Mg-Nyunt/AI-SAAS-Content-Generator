<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Domain\Identity\Actions\RevokeUserSessions;
use App\Domain\Identity\Actions\VerifyEmailAddress;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(
        private RevokeUserSessions $revokeSessions,
        private VerifyEmailAddress $verifyEmail,
    ) {}

    /**
     * Validate and reset the user's forgotten password. Every session ends. Using the reset
     * link proves control of the inbox, so an unverified email becomes verified, with the
     * signup bonus, in the same transaction as the new password (HLD B1.3, F-13, D-042).
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        DB::transaction(function () use ($user, $input): void {
            $user->forceFill(['password' => $input['password']])->save();

            if (! $user->hasVerifiedEmail()) {
                $this->verifyEmail->handle($user);
            }
        });

        $this->revokeSessions->handle($user);
    }
}
