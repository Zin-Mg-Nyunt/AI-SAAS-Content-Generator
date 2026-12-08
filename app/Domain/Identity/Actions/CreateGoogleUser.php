<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Results\EmailVerificationResult;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a Google-only account (no password) with its social account (HLD B1.2). When Google
 * says the email is verified, the account is verified with the signup bonus in the same
 * transaction (D-042) and the dashboard toast is flashed. Otherwise the usual verification
 * email is sent. The caller checks the registration gate first.
 */
class CreateGoogleUser
{
    public function __construct(private VerifyEmailAddress $verifyEmail) {}

    public function handle(string $providerUserId, string $email, ?string $name, bool $emailVerified): User
    {
        /** @var EmailVerificationResult|null $verification */
        $verification = null;

        $user = DB::transaction(function () use ($providerUserId, $email, $name, $emailVerified, &$verification): User {
            $user = User::create([
                'name' => Str::limit(trim((string) $name) ?: Str::before($email, '@'), 255, ''),
                'email' => $email,
            ]);

            $user->socialAccounts()->create([
                'provider' => 'google',
                'provider_user_id' => $providerUserId,
                'email' => $email,
            ]);

            if ($emailVerified) {
                $verification = $this->verifyEmail->handle($user);
            }

            return $user;
        });

        event(new Registered($user));
        $verification?->flash();

        return $user;
    }
}
