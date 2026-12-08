<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Exceptions\CreditException;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Identity\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

function ledger(): CreditLedger
{
    return app(CreditLedger::class);
}

function walletOf(User $user, int $balance, int $reserved = 0): User
{
    $user->wallet->forceFill(['balance' => $balance, 'reserved' => $reserved])->save();

    return $user;
}

function balanceOf(User $user): int
{
    return $user->wallet()->value('balance');
}

describe('grant', function () {
    test('adds the signup bonus with one ledger row', function () {
        $user = User::factory()->create();

        $row = ledger()->grant($user, 20);

        expect(balanceOf($user))->toBe(20)
            ->and($row->type)->toBe(CreditTransactionType::SignupBonus)
            ->and([$row->amount, $row->balance_before, $row->balance_after])->toBe([20, 0, 20])
            ->and([$row->reference_type, $row->reference_id])->toBe(['user', (string) $user->id]);
    });

    test('refuses a second bonus and keeps the balance', function () {
        $user = User::factory()->create();
        ledger()->grant($user, 20);

        expect(fn () => ledger()->grant($user, 20))->toThrow(UniqueConstraintViolationException::class)
            ->and(balanceOf($user))->toBe(20)
            ->and(CreditTransaction::query()->count())->toBe(1);
    });

    test('refuses a deleted account and a non-positive amount', function () {
        $deleted = User::factory()->create();
        $deleted->forceFill(['status' => UserStatus::Deleted])->save();

        expect(fn () => ledger()->grant($deleted, 20))->toThrow(CreditException::class, 'deleted')
            ->and(fn () => ledger()->grant(User::factory()->create(), 0))->toThrow(CreditException::class)
            ->and(CreditTransaction::query()->count())->toBe(0);
    });
});

describe('adjust', function () {
    test('adds or deducts with the admin and reason recorded', function () {
        $user = walletOf(User::factory()->create(), 10);
        $admin = User::factory()->superAdmin()->create();

        $added = ledger()->adjust($user, 5, $admin, ' Goodwill ');
        $deducted = ledger()->adjust($user, -3, $admin, 'Correction');

        expect(balanceOf($user))->toBe(12)
            ->and([$added->balance_before, $added->balance_after, $added->admin_id, $added->reason])->toBe([10, 15, $admin->id, 'Goodwill'])
            ->and([$deducted->amount, $deducted->balance_after])->toBe([-3, 12])
            ->and($deducted->type)->toBe(CreditTransactionType::AdminAdjustment);
    });

    test('a deduction may not go below the reserved credits', function () {
        $user = walletOf(User::factory()->create(), 5, 1);
        $admin = User::factory()->superAdmin()->create();

        expect(fn () => ledger()->adjust($user, -5, $admin, 'Too much'))->toThrow(CreditException::class, 'enough')
            ->and(balanceOf($user))->toBe(5);

        ledger()->adjust($user, -4, $admin, 'All available');

        expect(balanceOf($user))->toBe(1);
    });

    test('refuses zero, a blank reason and a gain for a deleted account', function () {
        $user = User::factory()->create();
        $admin = User::factory()->superAdmin()->create();
        $deleted = User::factory()->create();
        $deleted->forceFill(['status' => UserStatus::Deleted])->save();

        expect(fn () => ledger()->adjust($user, 0, $admin, 'Zero'))->toThrow(CreditException::class)
            ->and(fn () => ledger()->adjust($user, 5, $admin, '   '))->toThrow(CreditException::class, 'reason')
            ->and(fn () => ledger()->adjust($deleted, 5, $admin, 'Gift'))->toThrow(CreditException::class, 'deleted')
            ->and(CreditTransaction::query()->count())->toBe(0);
    });
});

describe('debitForGeneration', function () {
    test('charges a completed or a confirmed cancelled generation once', function () {
        $user = walletOf(User::factory()->create(), 3, 1);

        $completed = ledger()->debitForGeneration($user, '01JABCDEFGHJKMNPQRSTVWXYZ0', 1);
        $cancelled = ledger()->debitForGeneration($user, '01JABCDEFGHJKMNPQRSTVWXYZ1', 1, cancelledAfterOutput: true);

        expect(balanceOf($user))->toBe(1)
            ->and($completed->type)->toBe(CreditTransactionType::Generation)
            ->and($cancelled->type)->toBe(CreditTransactionType::GenerationCancelled)
            ->and([$completed->reference_type, $completed->reference_id])->toBe(['generation', '01JABCDEFGHJKMNPQRSTVWXYZ0'])
            ->and(fn () => ledger()->debitForGeneration($user, '01JABCDEFGHJKMNPQRSTVWXYZ0', 1))->toThrow(UniqueConstraintViolationException::class)
            ->and(balanceOf($user))->toBe(1);
    });

    test('uses the held credit, but never goes below zero', function () {
        $held = walletOf(User::factory()->create(), 1, 1);
        $empty = User::factory()->create();

        ledger()->debitForGeneration($held, '01JABCDEFGHJKMNPQRSTVWXYZ2', 1);

        expect(balanceOf($held))->toBe(0)
            ->and(fn () => ledger()->debitForGeneration($empty, '01JABCDEFGHJKMNPQRSTVWXYZ3', 1))->toThrow(CreditException::class, 'enough');
    });
});

describe('forfeitOnDeletion', function () {
    test('writes one row for the whole balance and leaves 0', function () {
        $user = walletOf(User::factory()->create(), 37);

        $row = ledger()->forfeitOnDeletion($user);

        expect(balanceOf($user))->toBe(0)
            ->and($row->type)->toBe(CreditTransactionType::AccountDeletionForfeit)
            ->and([$row->amount, $row->balance_before, $row->balance_after])->toBe([-37, 37, 0]);
    });

    test('writes nothing for an empty wallet', function () {
        expect(ledger()->forfeitOnDeletion(User::factory()->create()))->toBeNull()
            ->and(CreditTransaction::query()->count())->toBe(0);
    });

    test('refuses while a reservation is open', function () {
        $user = walletOf(User::factory()->create(), 5, 1);

        expect(fn () => ledger()->forfeitOnDeletion($user))->toThrow(CreditException::class, 'reservations')
            ->and(balanceOf($user))->toBe(5);
    });
});

test('locks the user row before the wallet', function () {
    $user = User::factory()->create();

    DB::enableQueryLog();
    ledger()->grant($user, 20);
    $locks = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'for update'))->values();
    DB::disableQueryLog();

    expect($locks)->toHaveCount(2)
        ->and($locks[0])->toContain('from `users`')
        ->and($locks[1])->toContain('from `wallets`');
});

test('joins an outer transaction and rolls back with it', function () {
    $user = User::factory()->create();

    try {
        DB::transaction(function () use ($user): void {
            ledger()->grant($user, 20);

            throw new RuntimeException('outer failure');
        });
    } catch (RuntimeException) {
    }

    expect(balanceOf($user))->toBe(0)
        ->and(CreditTransaction::query()->count())->toBe(0);
});
