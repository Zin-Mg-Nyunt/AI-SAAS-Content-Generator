<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Admin\AdminAudit;
use App\Domain\Billing\ReservationService;
use App\Domain\Generation\GenerationLifecycle;
use App\Domain\Identity\Enums\SuspensionType;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Exceptions\AdminUserActionException;
use App\Domain\Identity\Models\UserSuspension;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Suspends a user (HLD B5.4): one transaction writes the history row, the user's
 * suspended_until / permanent flag and the audit entry, and cancels a queued unclaimed generation
 * (credit released). Then every session ends; login is refused with the suspension message.
 * Credits, content and pending payments are untouched. A superadmin is never suspended (D-039).
 */
class SuspendUser
{
    public function __construct(
        private ReservationService $reservations,
        private GenerationLifecycle $lifecycle,
        private RevokeUserSessions $revokeSessions,
        private AdminAudit $audit,
    ) {}

    /**
     * @param  CarbonInterface|null  $until  null suspends permanently
     *
     * @throws AdminUserActionException
     */
    public function handle(User $user, ?CarbonInterface $until, string $reason, User $admin): UserSuspension
    {
        if ($user->isSuperAdmin()) {
            throw AdminUserActionException::superAdmin();
        }

        if ($until !== null && ! $until->isFuture()) {
            throw AdminUserActionException::endInPast();
        }

        $suspension = DB::transaction(function () use ($user, $until, $reason, $admin): UserSuspension {
            [$lockedUser] = $this->reservations->lockWallet($user);

            if ($lockedUser->status === UserStatus::Deleted) {
                throw AdminUserActionException::deleted();
            }

            $before = self::state($lockedUser);

            // A new suspension replaces any one still open (e.g. extending 7 days to permanent).
            UserSuspension::query()->open()->where('user_id', $lockedUser->id)->update([
                'ended_at' => now(),
                'ended_by' => $admin->id,
                'end_reason' => 'Replaced by a new suspension.',
            ]);

            $suspension = UserSuspension::query()->create([
                'user_id' => $lockedUser->id,
                'admin_id' => $admin->id,
                'type' => $until === null ? SuspensionType::Permanent : SuspensionType::Temporary,
                'starts_at' => now(),
                'ends_at' => $until,
                'reason' => $reason,
            ]);

            $lockedUser->forceFill([
                'suspended_until' => $until,
                'suspended_permanently' => $until === null,
            ])->save();

            $cancelled = $this->lifecycle->cancelQueuedForSuspension($lockedUser->id);

            $this->audit->record($admin, 'user.suspended', 'user', $lockedUser->id, $before, [
                ...self::state($lockedUser),
                'reason' => $reason,
                'queued_generation_cancelled' => $cancelled,
            ]);

            return $suspension;
        });

        $this->revokeSessions->handle($user);

        return $suspension;
    }

    /**
     * @return array{suspended_until: string|null, suspended_permanently: bool}
     */
    public static function state(User $user): array
    {
        return [
            'suspended_until' => $user->suspended_until?->toJSON(),
            'suspended_permanently' => (bool) $user->suspended_permanently,
        ];
    }
}
