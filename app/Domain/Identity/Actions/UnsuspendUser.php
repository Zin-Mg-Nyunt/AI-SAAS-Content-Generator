<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Admin\AdminAudit;
use App\Domain\Identity\Exceptions\AdminUserActionException;
use App\Domain\Identity\Models\UserSuspension;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ends a suspension early (HLD B5.4): closes the open row with the admin and reason, clears the
 * user's suspension fields and writes the audit entry, in one transaction.
 */
class UnsuspendUser
{
    public function __construct(private AdminAudit $audit) {}

    /**
     * @throws AdminUserActionException
     */
    public function handle(User $user, string $reason, User $admin): void
    {
        DB::transaction(function () use ($user, $reason, $admin): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $lockedUser->isSuspended()) {
                throw AdminUserActionException::notSuspended();
            }

            $before = SuspendUser::state($lockedUser);

            UserSuspension::query()->open()->where('user_id', $lockedUser->id)->update([
                'ended_at' => now(),
                'ended_by' => $admin->id,
                'end_reason' => $reason,
            ]);

            $lockedUser->forceFill(['suspended_until' => null, 'suspended_permanently' => false])->save();

            $this->audit->record($admin, 'user.unsuspended', 'user', $lockedUser->id, $before, [
                ...SuspendUser::state($lockedUser),
                'reason' => $reason,
            ]);
        });
    }
}
