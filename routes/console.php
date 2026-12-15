<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Wallet balances must equal the sum of their ledger rows (HLD C3).
Schedule::command('app:check-credit-consistency')->dailyAt('03:00')->withoutOverlapping();

// Heartbeat watchdog and Queue Wait Expiry (HLD C5, C5.1).
Schedule::command('app:generation-watchdog')->everyThirtySeconds()->withoutOverlapping();

// Stream events are replayable for 10 minutes after a generation ends (HLD C6.2).
Schedule::command('app:purge-stream-events')->everyTenMinutes()->withoutOverlapping();

// Payments still Pending after their checkout closed (HLD B3.3 D). In the background: it waits for
// Stripe, and must not hold up the generation watchdog.
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping(30)->runInBackground();

// Expired suspensions are written to the Account Activity history (HLD B5.4).
Schedule::command('app:close-expired-suspensions')->everyMinute()->withoutOverlapping();
