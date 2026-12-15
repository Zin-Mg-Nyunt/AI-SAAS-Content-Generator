<?php

namespace App\Console\Commands;

use App\Domain\Identity\Models\UserSuspension;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Closes suspension rows whose end date passed, for the Account Activity history (HLD B5.4).
 * Access never waits for this: `suspended_until < now()` already means not suspended. The user's
 * own fields are left as they are; they no longer count.
 */
#[Signature('app:close-expired-suspensions')]
#[Description('Close suspension history rows whose end date has passed')]
class CloseExpiredSuspensions extends Command
{
    public function handle(): int
    {
        $closed = UserSuspension::query()
            ->open()
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->update(['ended_at' => DB::raw('ends_at'), 'updated_at' => now()]);

        if ($closed > 0) {
            $this->components->info("Closed {$closed} expired suspension(s).");
        }

        return self::SUCCESS;
    }
}
