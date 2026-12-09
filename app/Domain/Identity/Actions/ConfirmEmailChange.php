<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Exceptions\EmailChangeException;
use App\Domain\Identity\Models\EmailChangeRequest;
use App\Domain\Identity\Results\EmailChangeResult;
use App\Models\User;
use App\Notifications\EmailChangedNotice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Applies an email change after the person confirms it on the page the emailed link opens
 * (HLD B1.3, D-044). Opening the link only calls `preview()`, which changes nothing, so an email
 * scanner that follows the link can't confirm the change. `handle()` locks the user row first (HLD C3), then the request. The new address becomes the account email
 * and proves the inbox, so an unverified account is verified through VerifyEmailAddress in the same
 * transaction (the signup bonus follows its normal once-per-email rule). The old email's bonus
 * hash is never touched. Other sessions end; a queued notice goes to the old address.
 */
class ConfirmEmailChange
{
    public function __construct(
        private VerifyEmailAddress $verifyEmail,
        private RevokeUserSessions $revokeSessions,
    ) {}

    /**
     * Checks a link without changing or consuming anything, for the confirmation page (GET).
     *
     * @throws EmailChangeException
     */
    public function preview(string $token): EmailChangeRequest
    {
        $request = EmailChangeRequest::query()
            ->with('user')
            ->where('token_hash', EmailChangeRequest::hashToken($token))
            ->first();

        if ($request === null) {
            throw EmailChangeException::invalidLink();
        }

        $blocker = $this->blocker($request->user, $request);

        if ($blocker !== null) {
            throw $blocker;
        }

        return $request;
    }

    /**
     * Applies the change (POST): revalidates the token, expiry, account and address under the
     * user lock, and consumes the token.
     *
     * @throws EmailChangeException
     */
    public function handle(string $token, ?string $keepSessionId = null): EmailChangeResult
    {
        $hash = EmailChangeRequest::hashToken($token);
        $found = EmailChangeRequest::query()->where('token_hash', $hash)->first();

        if ($found === null) {
            throw EmailChangeException::invalidLink();
        }

        try {
            $outcome = DB::transaction(fn (): EmailChangeResult|EmailChangeException => $this->apply($found->user_id, $hash));
        } catch (UniqueConstraintViolationException) {
            // Someone registered the address between our check and the update.
            throw EmailChangeException::emailInUse();
        }

        if ($outcome instanceof EmailChangeException) {
            throw $outcome;
        }

        $this->revokeSessions->handle($outcome->user, $keepSessionId);

        Notification::route('mail', $outcome->oldEmail)->notify(new EmailChangedNotice($outcome->user->email));

        return $outcome;
    }

    /**
     * Failures are returned, not thrown, so that removing a dead request is not rolled back.
     */
    private function apply(int $userId, string $hash): EmailChangeResult|EmailChangeException
    {
        $user = User::query()->whereKey($userId)->lockForUpdate()->first();
        $request = EmailChangeRequest::query()->where('token_hash', $hash)->lockForUpdate()->first();

        if ($user === null || $request === null || ! hash_equals($request->token_hash, $hash)) {
            return EmailChangeException::invalidLink();
        }

        $blocker = $this->blocker($user, $request);

        if ($blocker !== null) {
            if ($blocker->isEmailInUse()) {
                $request->delete();
            }

            return $blocker;
        }

        $oldEmail = $user->email;
        $wasVerified = $user->hasVerifiedEmail();

        $user->forceFill(['email' => $request->new_email])->save();

        if ($wasVerified) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $verification = null;
        } else {
            $verification = $this->verifyEmail->handle($user);
        }

        $request->delete();

        return new EmailChangeResult($user->refresh(), $oldEmail, $verification);
    }

    /**
     * Why this request can't be applied now, or null. Read only; shared by the page and the POST.
     */
    private function blocker(User $user, EmailChangeRequest $request): ?EmailChangeException
    {
        if ($request->isExpired()) {
            return EmailChangeException::expiredLink();
        }

        if ($user->status !== UserStatus::Active || $user->isSuspended()) {
            return EmailChangeException::accountUnavailable();
        }

        if (User::query()->where('email', $request->new_email)->whereKeyNot($user->id)->exists()) {
            return EmailChangeException::emailInUse();
        }

        return null;
    }
}
