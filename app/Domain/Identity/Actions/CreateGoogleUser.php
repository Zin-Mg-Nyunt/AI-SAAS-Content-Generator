<?php

namespace App\Domain\Identity\Actions;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a Google-only account (no password) with its social account (HLD B1.2). When Google
 * says the email is verified, the account starts verified and `Verified` fires, which is where
 * the signup bonus is granted (phase 3). Otherwise the usual verification email is sent.
 * The caller checks the registration gate first.
 */
class CreateGoogleUser
{
    public function handle(string $providerUserId, string $email, ?string $name, bool $emailVerified): User
    {
        $user = DB::transaction(function () use ($providerUserId, $email, $name, $emailVerified): User {
            $user = User::create([
                'name' => Str::limit(trim((string) $name) ?: Str::before($email, '@'), 255, ''),
                'email' => $email,
            ]);

            if ($emailVerified) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $user->socialAccounts()->create([
                'provider' => 'google',
                'provider_user_id' => $providerUserId,
                'email' => $email,
            ]);

            return $user;
        });

        event(new Registered($user));

        if ($emailVerified) {
            event(new Verified($user));
        }

        return $user;
    }
}
