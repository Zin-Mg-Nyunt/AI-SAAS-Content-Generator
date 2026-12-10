<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Models\CreditReservation;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;

test('passes when every wallet matches its ledger', function () {
    app(CreditLedger::class)->grant(User::factory()->create(), 20);
    User::factory()->create();

    $this->artisan('app:check-credit-consistency')
        ->expectsOutputToContain('match')
        ->assertSuccessful();
});

test('logs a critical error and fails on a mismatch', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 20);
    $user->wallet->forceFill(['balance' => 25])->save();

    Log::shouldReceive('critical')->once()->withArgs(fn (string $message, array $context) => $context['wallets'] === [
        ['user_id' => $user->id, 'balance' => 25, 'ledger_total' => 20],
    ]);

    $this->artisan('app:check-credit-consistency')->assertFailed();
});

test('runs every day', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'app:check-credit-consistency'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 3 * * *');
});

test('logs a critical error when reserved credits do not match open reservations', function () {
    $reservation = CreditReservation::factory()->create(['amount' => 1]);
    $userId = $reservation->user_id;

    Log::shouldReceive('critical')->once()->withArgs(fn (string $message, array $context) => $context['reserved'] === [
        ['user_id' => $userId, 'reserved' => 0, 'open_reservations' => 1],
    ]);

    $this->artisan('app:check-credit-consistency')->assertFailed();
});
