<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Wallet balances must equal the sum of their ledger rows (HLD C3).
Schedule::command('app:check-credit-consistency')->dailyAt('03:00')->withoutOverlapping();
