<?php

use App\Domain\Admin\AdminAudit;
use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Enums\CreditTransactionType;
use App\Domain\Billing\Enums\ReservationStatus;
use App\Domain\Billing\Models\CreditReservation;
use App\Domain\Billing\Models\CreditTransaction;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Identity\Enums\SuspensionType;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\UserSuspension;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Kyaw Min']);
});

/** A generation holding one credit, as StartGeneration leaves it. */
function adminHeldGeneration(User $user, string $state = 'queued'): Generation
{
    $factory = Generation::factory()->for($user);
    $generation = ($state === 'processing' ? $factory->processing() : $factory)->create();
    CreditReservation::factory()->create(['generation_id' => $generation->id]);
    $user->wallet()->increment('reserved');

    return $generation;
}

test('only the superadmin opens the admin user pages', function () {
    $user = User::factory()->create();

    $this->get(route('admin.users.index'))->assertRedirect();
    $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($user)->postJson(route('admin.users.suspend', $user), ['until' => null, 'reason' => 'x'])->assertForbidden();
});

test('the list filters by search and status and leaves deleted accounts out', function () {
    $active = User::factory()->create(['name' => 'Aung Aung']);
    User::factory()->unverified()->create(['name' => 'Aung Unverified']);
    User::factory()->suspended()->create(['name' => 'Aung Suspended']);
    $deleted = User::factory()->create(['name' => 'Aung Deleted']);
    Queue::fake();
    app(DeleteAccount::class)->handle($deleted);

    $this->actingAs($this->admin)
        ->get(route('admin.users.index', ['q' => 'aung', 'status' => 'active']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->where('filters', ['q' => 'aung', 'status' => 'active'])
            ->where('total', 4)
            ->has('users.data', 1)
            ->where('users.data.0.id', $active->id)
            ->where('users.data.0.status', 'active')
            ->where('users.data.0.sign_in_methods', ['password']));

    $this->actingAs($this->admin)
        ->get(route('admin.users.index', ['status' => 'suspended']))
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 1)->where('users.data.0.name', 'Aung Suspended'));
});

test('user detail shows metadata but never the prompt', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 5);
    $generation = Generation::factory()->for($user)->ended()->create(['prompt' => 'My private topic']);
    app(CreditLedger::class)->debitForGeneration($user, $generation->id, 1);

    $response = $this->actingAs($this->admin)->get(route('admin.users.show', ['user' => $user, 'tab' => 'credits']));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('admin/UserDetail')
        ->where('user.balance', 4)
        ->where('filters.tab', 'credits')
        ->where('generations.data.0.id', $generation->id)
        ->where('generations.data.0.template_name', 'Blog Article Writer')
        ->where('transactions.data.0.reference', "Generation #{$generation->id}"));
    expect($response->getContent())->not->toContain('My private topic');
});

test('a deleted account has no detail page', function () {
    $user = User::factory()->create();
    Queue::fake();
    app(DeleteAccount::class)->handle($user);

    $this->actingAs($this->admin)->get(route('admin.users.show', $user))->assertNotFound();
});

test('a temporary suspension records history, ends sessions and cancels a queued generation', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 3);
    $generation = adminHeldGeneration($user);
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $until = now()->addDays(7)->startOfSecond();

    $this->actingAs($this->admin)
        ->postJson(route('admin.users.suspend', $user), ['until' => $until->toJSON(), 'reason' => 'Scripted requests'])
        ->assertOk();

    expect($user->fresh())
        ->isSuspended()->toBeTrue()
        ->suspended_until->toEqual($until);
    expect(UserSuspension::query()->sole())
        ->type->toBe(SuspensionType::Temporary)
        ->admin_id->toBe($this->admin->id)
        ->reason->toBe('Scripted requests');
    expect($generation->fresh())
        ->status->toBe(GenerationStatus::Cancelled)
        ->outcome_acknowledged_at->not->toBeNull();
    expect(CreditReservation::query()->sole()->status)->toBe(ReservationStatus::Released)
        ->and($user->wallet()->first()->reserved)->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(AdminActivityLog::query()->sole())
        ->action->toBe('user.suspended')
        ->after->toMatchArray(['reason' => 'Scripted requests', 'queued_generation_cancelled' => true]);
});

test('a suspension lets a generation that is already running finish', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 3);
    $generation = adminHeldGeneration($user, 'processing');

    $this->actingAs($this->admin)
        ->postJson(route('admin.users.suspend', $user), ['until' => null, 'reason' => 'Abuse'])
        ->assertOk();

    expect($generation->fresh()->status)->toBe(GenerationStatus::Processing)
        ->and($user->fresh()->suspended_permanently)->toBeTrue()
        ->and(UserSuspension::query()->sole()->type)->toBe(SuspensionType::Permanent);
});

test('suspension needs a reason and an end in the future', function () {
    $user = User::factory()->create();

    $this->actingAs($this->admin)
        ->postJson(route('admin.users.suspend', $user), ['until' => now()->subHour()->toJSON(), 'reason' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['until', 'reason']);

    expect($user->fresh()->isSuspended())->toBeFalse();
});

test('the superadmin is never suspended or deleted', function () {
    $other = User::factory()->superAdmin()->create();

    $this->actingAs($this->admin)->postJson(route('admin.users.suspend', $other), ['until' => null, 'reason' => 'x'])->assertConflict();
    $this->actingAs($this->admin)->deleteJson(route('admin.users.destroy', $other), ['reason' => 'x'])->assertConflict();

    expect($other->fresh())->isSuspended()->toBeFalse()->status->toBe(UserStatus::Active)
        ->and(AdminActivityLog::query()->count())->toBe(0);
});

test('unsuspending closes the open row with the admin and reason', function () {
    $user = User::factory()->create();
    $this->actingAs($this->admin)->postJson(route('admin.users.suspend', $user), ['until' => null, 'reason' => 'Abuse']);

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.users.unsuspend', $user), ['reason' => 'Appeal accepted'])
        ->assertOk();

    expect($user->fresh()->isSuspended())->toBeFalse();
    expect(UserSuspension::query()->sole())
        ->ended_at->not->toBeNull()
        ->ended_by->toBe($this->admin->id)
        ->end_reason->toBe('Appeal accepted');
    expect(AdminActivityLog::query()->latest('id')->first()->action)->toBe('user.unsuspended');

    $this->actingAs($this->admin)->deleteJson(route('admin.users.unsuspend', $user), ['reason' => 'Again'])->assertConflict();
});

test('the scheduled task closes suspensions whose end passed', function () {
    $user = User::factory()->create(['suspended_until' => now()->subMinute()]);
    $suspension = UserSuspension::query()->create([
        'user_id' => $user->id, 'admin_id' => $this->admin->id, 'type' => SuspensionType::Temporary,
        'starts_at' => now()->subDay(), 'ends_at' => now()->subMinute()->startOfSecond(), 'reason' => 'Spam',
    ]);

    $this->artisan('app:close-expired-suspensions')->assertSuccessful();

    expect($suspension->fresh())
        ->ended_at->toEqual($suspension->ends_at)
        ->ended_by->toBeNull();
});

test('credit adjustments write the ledger and the audit log', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 10);

    $this->actingAs($this->admin)
        ->postJson(route('admin.users.credits', $user), ['amount' => -4, 'reason' => 'Duplicate bonus'])
        ->assertOk();

    expect(CreditTransaction::query()->where('type', CreditTransactionType::AdminAdjustment)->sole())
        ->amount->toBe(-4)
        ->admin_id->toBe($this->admin->id)
        ->reason->toBe('Duplicate bonus');
    expect(AdminActivityLog::query()->sole())
        ->action->toBe('user.credits_adjusted')
        ->before->toEqual(['balance' => 10])
        ->after->toEqual(['balance' => 6, 'amount' => -4, 'reason' => 'Duplicate bonus']);
});

test('a deduction may not go below the available credits', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 2);
    adminHeldGeneration($user);

    $this->actingAs($this->admin)
        ->postJson(route('admin.users.credits', $user), ['amount' => -2, 'reason' => 'Correction'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');

    $this->actingAs($this->admin)
        ->postJson(route('admin.users.credits', $user), ['amount' => 0, 'reason' => 'Correction'])
        ->assertJsonValidationErrors('amount');

    expect($user->wallet()->first()->balance)->toBe(2)
        ->and(AdminActivityLog::query()->count())->toBe(0);
});

test('an admin deletion runs the deletion process and records the reason', function () {
    Queue::fake();
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 7);

    $this->actingAs($this->admin)
        ->deleteJson(route('admin.users.destroy', $user), ['reason' => 'Owner asked by email'])
        ->assertOk();

    expect($user->fresh()->status)->toBe(UserStatus::Deleted);
    expect(AdminActivityLog::query()->sole())
        ->action->toBe('user.deleted')
        ->after->toEqual(['status' => 'deleted', 'forfeited' => 7, 'reason' => 'Owner asked by email']);
});

test('the audit log redacts secrets and is insert-only', function () {
    $log = app(AdminAudit::class)->record($this->admin, 'provider.updated', 'provider', 1,
        ['api_key' => 'old-key', 'name' => 'Gemini'],
        ['nested' => ['client_secret' => 'abc', 'password' => null], 'system_prompt' => 'Write well.'],
    );

    expect($log->fresh())
        ->before->toEqual(['api_key' => AdminAudit::REDACTED, 'name' => 'Gemini'])
        ->after->toEqual(['nested' => ['client_secret' => AdminAudit::REDACTED, 'password' => null], 'system_prompt' => 'Write well.']);
    expect(fn () => $log->update(['action' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});
