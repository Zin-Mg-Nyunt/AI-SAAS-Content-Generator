<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Admin\AdminAudit;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Jobs\ExpireOpenCheckouts;
use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Billing\ReservationService;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Exceptions\AccountDeletionException;
use App\Domain\Identity\Models\EmailChangeRequest;
use App\Domain\Identity\Models\LoginEvent;
use App\Domain\Identity\Models\SocialAccount;
use App\Domain\Identity\Models\UserSuspension;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes an account (HLD B1.4, B3.5, F-Q2, F-Q3), for the user's own request and for an admin
 * (B5.3). One transaction, locking user → wallet → generations in id order → reservations in id
 * order: every open reservation is released, one forfeit row takes the balance to 0, content,
 * tones, generations, sign-in methods and 2FA are removed, and the user row becomes a tombstone
 * so ledger rows and payments keep their owner. After commit: open Stripe checkouts are expired
 * and every session ends. A worker of a removed generation stops at its next flush (F-04).
 * Who may delete and how they confirm is checked by the caller.
 */
class DeleteAccount
{
    public function __construct(
        private ReservationService $reservations,
        private CreditLedger $ledger,
        private RevokeUserSessions $revokeSessions,
        private AdminAudit $audit,
    ) {}

    /**
     * @return bool false when the account was already deleted
     *
     * @throws AccountDeletionException
     */
    public function handle(User $user, ?User $admin = null, ?string $reason = null): bool
    {
        if ($user->isSuperAdmin()) {
            throw AccountDeletionException::superAdmin();
        }

        $deleted = DB::transaction(function () use ($user, $admin, $reason): bool {
            [$lockedUser, $wallet] = $this->reservations->lockWallet($user);

            if ($lockedUser->status === UserStatus::Deleted) {
                return false;
            }

            $generations = Generation::query()
                ->where('user_id', $lockedUser->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            CreditReservation::query()
                ->where('user_id', $lockedUser->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($generations as $generation) {
                $this->reservations->release($generation);
            }

            $balanceBefore = (int) $wallet->fresh()?->balance;
            $this->ledger->forfeitOnDeletion($lockedUser);

            Content::query()->where('user_id', $lockedUser->id)->delete();
            CustomTone::query()->where('user_id', $lockedUser->id)->delete();
            Generation::query()->where('user_id', $lockedUser->id)->delete();
            EmailChangeRequest::query()->where('user_id', $lockedUser->id)->delete();
            SocialAccount::query()->where('user_id', $lockedUser->id)->delete();
            LoginEvent::query()->where('user_id', $lockedUser->id)->delete();
            UserSuspension::query()->open()->where('user_id', $lockedUser->id)->update([
                'ended_at' => now(),
                'ended_by' => $admin?->id,
                'end_reason' => 'Account deleted.',
            ]);

            if ($lockedUser->email !== null) {
                DB::table('password_reset_tokens')->where('email', $lockedUser->email)->delete();
            }

            $lockedUser->forceFill([
                'status' => UserStatus::Deleted,
                'name' => '',
                'email' => null,
                'password' => null,
                'email_verified_at' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'suspended_until' => null,
                'suspended_permanently' => false,
                'deleted_at' => now(),
            ])->save();

            if ($admin !== null) {
                $this->audit->record($admin, 'user.deleted', 'user', $lockedUser->id,
                    ['status' => 'active', 'balance' => $balanceBefore],
                    ['status' => 'deleted', 'forfeited' => $balanceBefore, 'reason' => $reason],
                );
            }

            return true;
        });

        if ($deleted) {
            ExpireOpenCheckouts::dispatch($user->id);
            $this->revokeSessions->handle($user->refresh());
        }

        return $deleted;
    }
}
