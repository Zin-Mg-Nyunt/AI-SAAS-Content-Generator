<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Exceptions\CreditException;
use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\ReservationService;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function reservations(): ReservationService
{
    return app(ReservationService::class);
}

/** A user with `$credits`, one queued generation and its reservation of 1. */
function reservedGeneration(int $credits = 5): Generation
{
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, $credits);
    $generation = Generation::factory()->for($user)->create();

    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = reservations()->lockWallet($user);
        reservations()->reserve($wallet, $generation, 1);
    });

    return $generation;
}

test('reserving holds the credit without spending it', function () {
    $generation = reservedGeneration(5);
    $wallet = $generation->user->wallet->fresh();

    expect($wallet->balance)->toBe(5)
        ->and($wallet->reserved)->toBe(1)
        ->and($generation->reservation->status)->toBe(ReservationStatus::Reserved)
        ->and(CreditTransaction::query()->where('type', CreditTransactionType::Generation)->count())->toBe(0);
});

test('reserving refuses more than the available credits', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 1);
    $first = Generation::factory()->for($user)->ended()->create();
    $second = Generation::factory()->for($user)->create();

    DB::transaction(function () use ($user, $first) {
        [, $wallet] = reservations()->lockWallet($user);
        reservations()->reserve($wallet, $first, 1);
    });

    expect(fn () => DB::transaction(function () use ($user, $second) {
        [, $wallet] = reservations()->lockWallet($user);
        reservations()->reserve($wallet, $second, 1);
    }))->toThrow(CreditException::class);
});

test('finalising charges once: one ledger row, balance and reserved both drop', function (bool $afterOutput, CreditTransactionType $type) {
    $generation = reservedGeneration(5);

    $first = DB::transaction(fn () => reservations()->finalise($generation->user, $generation, $afterOutput));
    $second = DB::transaction(fn () => reservations()->finalise($generation->user, $generation, $afterOutput));
    $wallet = $generation->user->wallet->fresh();

    expect($first)->toBeTrue()
        ->and($second)->toBeFalse()
        ->and($wallet->balance)->toBe(4)
        ->and($wallet->reserved)->toBe(0)
        ->and($generation->reservation->fresh()->status)->toBe(ReservationStatus::Finalized)
        ->and(CreditTransaction::query()->where('reference_id', $generation->id)->sole()->type)->toBe($type);
})->with([
    'completed' => [false, CreditTransactionType::Generation],
    'cancel confirmed after output' => [true, CreditTransactionType::GenerationCancelled],
]);

test('releasing gives the credit back once and writes no ledger row', function () {
    $generation = reservedGeneration(5);

    expect(DB::transaction(fn () => reservations()->release($generation)))->toBeTrue()
        ->and(DB::transaction(fn () => reservations()->release($generation)))->toBeFalse();

    $wallet = $generation->user->wallet->fresh();

    expect($wallet->balance)->toBe(5)
        ->and($wallet->reserved)->toBe(0)
        ->and(CreditTransaction::query()->where('reference_id', $generation->id)->exists())->toBeFalse();
});

test('a released reservation can never be charged, and a charged one never released', function () {
    $released = reservedGeneration();
    DB::transaction(fn () => reservations()->release($released));

    $charged = reservedGeneration();
    DB::transaction(fn () => reservations()->finalise($charged->user, $charged));

    expect(DB::transaction(fn () => reservations()->finalise($released->user, $released)))->toBeFalse()
        ->and(DB::transaction(fn () => reservations()->release($charged)))->toBeFalse()
        ->and($released->user->wallet->fresh()->balance)->toBe(5)
        ->and($charged->user->wallet->fresh()->balance)->toBe(4);
});

test('a generation without a reservation settles nothing', function () {
    $generation = Generation::factory()->create();

    expect(DB::transaction(fn () => reservations()->release($generation)))->toBeFalse()
        ->and(CreditReservation::query()->count())->toBe(0);
});
