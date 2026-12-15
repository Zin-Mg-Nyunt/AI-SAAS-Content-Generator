<?php

namespace App\Domain\Support\Jobs;

use App\Domain\Admin\Models\ErrorLog;
use App\Domain\Identity\Enums\UserStatus;
use App\Mail\CriticalErrorAlert;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * One alert email to one admin (HLD C7.5). A failure is caught here and logged as an Error, so it
 * can never raise another alert; the email is tried again later.
 */
class SendCriticalAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** Seconds before the next try. */
    private const array RETRY_AFTER = [60, 300, 900];

    public function __construct(
        public int $errorLogId,
        public int $adminId,
        public int $alertNumber,
        public bool $isFollowUp,
    ) {}

    public function handle(): void
    {
        $error = ErrorLog::query()->find($this->errorLogId);
        $admin = User::query()->find($this->adminId);

        if ($error === null || $admin === null || ! $admin->isSuperAdmin() || $admin->status !== UserStatus::Active || $admin->email === null) {
            return;
        }

        try {
            Mail::to($admin->email)->send(new CriticalErrorAlert($error, $this->isFollowUp));
        } catch (Throwable $exception) {
            // Only the class: the exception itself would be recorded as "mail server down", a critical.
            Log::error('A critical alert email could not be sent', ['reason' => $exception::class]);

            if ($this->attempts() < $this->tries) {
                $this->release(self::RETRY_AFTER[$this->attempts() - 1] ?? 900);
            }

            return;
        }

        // Counted once per alert, however many admins got it, and only when an email went out.
        ErrorLog::query()->whereKey($error->id)->where('alerts_sent', '<', $this->alertNumber)->update(['alerts_sent' => $this->alertNumber]);
    }
}
