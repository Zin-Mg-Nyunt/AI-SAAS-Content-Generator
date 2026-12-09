<?php

namespace App\Domain\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Deletes the user's rows in the database session table, so every browser must log in
 * again (HLD C7.1), and replaces the remember-me token so a remember cookie can't log back in
 * (D-044, R1). Used by password reset, password change, email change and, later, suspension.
 */
class RevokeUserSessions
{
    public function handle(User $user, ?string $exceptSessionId = null): int
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
