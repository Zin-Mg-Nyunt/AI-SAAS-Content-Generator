<?php

namespace App\Domain\Support;

use App\Domain\Admin\Models\ErrorLog;
use App\Domain\Identity\Enums\UserRole;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Support\Events\CriticalErrorRecorded;
use App\Domain\Support\Jobs\SendCriticalAlert;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Emails the active admins about critical errors, and nothing else (HLD C7.5, G-27): one email per
 * fingerprint, then a cooldown in which repeats only raise the counter. An error that still happens
 * after the cooldown sends a follow-up with the count.
 */
class AlertNotifier
{
    public function handle(CriticalErrorRecorded $event): void
    {
        $error = $event->error;

        // The claim and the queued emails are saved together, so neither exists without the other.
        DB::transaction(function () use ($error): void {
            $admins = User::query()
                ->where('role', UserRole::SuperAdmin)
                ->where('status', UserStatus::Active)
                ->whereNotNull('email')
                ->pluck('id');

            if ($admins->isEmpty() || ! $this->claim($error)) {
                return;
            }

            foreach ($admins as $adminId) {
                SendCriticalAlert::dispatch($error->id, (int) $adminId, $error->alerts_sent + 1, $error->last_alerted_at !== null);
            }
        });
    }

    /** One update decides it, so of two workers hitting the same error only one sends. */
    private function claim(ErrorLog $error): bool
    {
        return ErrorLog::query()
            ->whereKey($error->id)
            ->where(fn ($query) => $query
                ->whereNull('last_alerted_at')
                ->orWhere('last_alerted_at', '<=', now()->subMinutes((int) config('alerts.cooldown_minutes'))))
            ->update(['last_alerted_at' => now()]) === 1;
    }
}
