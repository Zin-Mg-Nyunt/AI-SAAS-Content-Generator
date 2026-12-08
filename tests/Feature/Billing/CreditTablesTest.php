<?php

use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Models\BonusEmailHash;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Billing\Models\Wallet;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

function ledgerRow(User $user, array $attributes = []): CreditTransaction
{
    return $user->creditTransactions()->create([
        'type' => CreditTransactionType::SignupBonus,
        'amount' => 20,
        'balance_before' => 0,
        'balance_after' => 20,
        'reference_type' => 'user',
        'reference_id' => (string) $user->id,
        ...$attributes,
    ]);
}

test('every new account starts with an empty wallet', function () {
    $user = User::factory()->create();

    $wallet = $user->wallet()->firstOrFail();

    expect($wallet->balance)->toBe(0)
        ->and($wallet->reserved)->toBe(0)
        ->and($wallet->available())->toBe(0)
        ->and(Wallet::query()->count())->toBe(1);
});

test('a superadmin created by command gets a wallet too', function () {
    $this->artisan('app:create-superadmin', ['--name' => 'Ada', '--email' => 'ada@example.com'])
        ->expectsQuestion('Password (at least 8 characters)', 'a-long-password')
        ->expectsQuestion('Confirm password', 'a-long-password')
        ->assertSuccessful();

    expect(User::query()->where('email', 'ada@example.com')->firstOrFail()->wallet)->not->toBeNull();
});

test('available credits are the balance minus the reserved credits', function () {
    expect((new Wallet)->forceFill(['balance' => 37, 'reserved' => 1])->available())->toBe(36);
});

test('the database refuses a negative balance or reservation', function (string $column) {
    $wallet = User::factory()->create()->wallet;

    expect(fn () => $wallet->forceFill([$column => -1])->save())->toThrow(QueryException::class);
})->with(['balance', 'reserved']);

test('ledger rows are insert-only', function () {
    $row = ledgerRow(User::factory()->create());

    expect(fn () => $row->update(['amount' => 99]))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class)
        ->and($row->fresh()->amount)->toBe(20);
});

test('the database refuses a second ledger row for the same reference', function () {
    $user = User::factory()->create();
    ledgerRow($user);

    expect(fn () => ledgerRow($user))->toThrow(UniqueConstraintViolationException::class);
});

test('an email hash can be stored only once', function () {
    BonusEmailHash::query()->create(['email_hash' => str_repeat('a', 64)]);

    expect(fn () => BonusEmailHash::query()->create(['email_hash' => str_repeat('a', 64)]))
        ->toThrow(UniqueConstraintViolationException::class);
});
