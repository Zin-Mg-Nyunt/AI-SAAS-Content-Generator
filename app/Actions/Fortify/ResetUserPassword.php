<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Domain\Identity\Actions\RevokeUserSessions;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private RevokeUserSessions $revokeSessions) {}

    /**
     * Validate and reset the user's forgotten password. Every session ends. Using the reset
     * link proves control of the inbox, so an unverified email becomes verified and the
     * Verified event fires, so the signup bonus follows its normal path (HLD B1.3, F-13).
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $newlyVerified = DB::transaction(function () use ($user, $input): bool {
            $wasVerified = $user->hasVerifiedEmail();

            $user->forceFill(['password' => $input['password']])->save();

            if (! $wasVerified) {
                $user->markEmailAsVerified();
            }

            return ! $wasVerified;
        });

        $this->revokeSessions->handle($user);

        if ($newlyVerified) {
            event(new Verified($user));
        }
    }
}
