<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\EmailChangeRequest;
use App\Models\User;
use App\Notifications\VerifyNewEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Starts or restarts an email change (HLD B1.3, D-044). The old email stays active. One open
 * request per user: a new request, or a resend, replaces the old one with a fresh token and
 * a fresh 60 minutes. The new address must not belong to a user or another open request.
 */
class RequestEmailChange
{
    public function handle(User $user, string $newEmail): void
    {
        $newEmail = Str::lower(trim($newEmail));
        $token = Str::random(64);

        DB::transaction(function () use ($user, $newEmail, $token): void {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (Str::lower($locked->email) === $newEmail) {
                throw ValidationException::withMessages(['new_email' => 'This is already your email address.']);
            }

            EmailChangeRequest::query()->where('user_id', $locked->id)->delete();
            EmailChangeRequest::query()->where('new_email', $newEmail)->where('expires_at', '<', now())->delete();

            if (User::query()->where('email', $newEmail)->exists()
                || EmailChangeRequest::query()->where('new_email', $newEmail)->exists()) {
                throw $this->taken();
            }

            try {
                $locked->emailChangeRequest()->create([
                    'new_email' => $newEmail,
                    'token_hash' => EmailChangeRequest::hashToken($token),
                    'expires_at' => now()->addMinutes(EmailChangeRequest::EXPIRES_MINUTES),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw $this->taken();
            }

            DB::afterCommit(fn () => Notification::route('mail', $newEmail)->notify(new VerifyNewEmail($token)));
        });
    }

    private function taken(): ValidationException
    {
        return ValidationException::withMessages(['new_email' => 'This email address is already in use.']);
    }
}
