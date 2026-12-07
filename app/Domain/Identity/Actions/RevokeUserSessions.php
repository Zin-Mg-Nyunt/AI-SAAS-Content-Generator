<?php

namespace App\Domain\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes the user's rows in the database session table, so every browser must log in
 * again (HLD C7.1). Used by password reset now; password change and suspension later.
 */
class RevokeUserSessions
{
    public function handle(User $user, ?string $exceptSessionId = null): int
    {
        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
