<?php

use App\Domain\Admin\Models\AdminActivityLog;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\Models\Payment;
use App\Domain\Generation\Enums\AttemptOutcome;
use App\Domain\Generation\Enums\AttemptPurpose;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Models\GenerationAttempt;
use App\Domain\Identity\Actions\DeleteAccount;
use App\Domain\Providers\Models\AiProviderModel;
use App\Domain\Support\Enums\ContactMessageStatus;
use App\Domain\Support\Models\ContactMessage;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Kyaw Min']);
});

test('only the superadmin opens the admin records', function () {
    $user = User::factory()->create();

    $this->get('/admin')->assertRedirect();
    foreach (['/admin', '/admin/messages', '/admin/transactions'] as $path) {
        $this->actingAs($user)->get($path)->assertForbidden();
    }
    $message = ContactMessage::factory()->create();
    $this->actingAs($user)->patchJson(route('admin.messages.update', $message), ['status' => 'read'])->assertForbidden();
});

test('the superadmin lands on a working dashboard', function () {
    $this->actingAs($this->admin)
        ->get('/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->where('filters.range', '30d')
            ->where('stats.total_users', 1)
            ->has('usage.buckets', 30));
});

test('dashboard counts follow the HLD definitions', function () {
    $user = User::factory()->create();
    User::factory()->suspended()->create();
    $model = AiProviderModel::factory()->active()->create(['model_id' => 'gemini-2.5-flash']);
    Generation::factory()->for($user)->ended(GenerationStatus::Completed)->create(['model_id' => 'gemini-2.5-flash']);
    Generation::factory()->for($user)->ended(GenerationStatus::Failed)->create(['model_id' => 'gemini-2.5-flash']);
    Generation::factory()->create();
    $paid = Payment::factory()->for($user)->paid()->create(['amount_cents' => 999, 'credits' => 150]);
    app(CreditLedger::class)->creditForPurchase($user, $paid);
    Payment::factory()->for($user)->create(['amount_cents' => 1999]);
    Payment::factory()->for($user)->failed()->create(['amount_cents' => 499]);
    GenerationAttempt::factory()->for($model, 'providerModel')->create(['purpose' => AttemptPurpose::User, 'outcome' => AttemptOutcome::Completed, 'first_token_ms' => 300]);
    GenerationAttempt::factory()->for($model, 'providerModel')->create(['purpose' => AttemptPurpose::User, 'outcome' => AttemptOutcome::Failed, 'first_token_ms' => null]);

    $this->actingAs($this->admin)
        ->get(route('admin.dashboard', ['range' => 'today']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.total_users', 4)
            ->where('stats.active_users', 3)
            ->where('stats.suspended_users', 1)
            ->where('stats.generations', ['completed' => 1, 'incomplete' => 0, 'failed' => 1])
            ->where('stats.revenue_cents', 999)
            ->where('stats.credits_sold', 150)
            ->where('usage.unit', 'hour')
            ->has('usage.buckets', 24)
            ->has('payments', 3)
            ->where('ops.queue_length', 1)
            ->where('ops.health.0.model_id', 'gemini-2.5-flash')
            ->where('ops.health.0.success_rate_last_hour', 0.5)
            ->where('ops.health.0.median_first_token_ms', 300));
});

test('a custom range is limited to a year and falls back when invalid', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard', ['range' => 'custom', 'from' => '2020-01-01', 'to' => '2026-12-15']))
        ->assertInertia(fn (Assert $page) => $page->where('filters', ['range' => 'custom', 'from' => '2025-12-15', 'to' => '2026-12-15']));

    $this->actingAs($this->admin)
        ->get(route('admin.dashboard', ['range' => 'custom', 'from' => 'nope']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.range', '30d'));
})->freezeTime();

test('the dashboard poll loads only the ops prop', function () {
    $this->actingAs($this->admin)
        ->get('/admin', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'admin/Dashboard',
            'X-Inertia-Partial-Data' => 'ops',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])
        ->assertOk()
        ->assertJsonMissingPath('props.stats')
        ->assertJsonPath('props.ops.new_messages', 0);
});

test('recent activity labels deleted users', function () {
    Queue::fake();
    $user = User::factory()->create();
    app(DeleteAccount::class)->handle($user, $this->admin, 'Asked by email');

    $this->actingAs($this->admin)
        ->get('/admin')
        ->assertInertia(fn (Assert $page) => $page
            ->where('ops.activities.0.action', 'user.deleted')
            ->where('ops.activities.0.target_label', "Deleted user #{$user->id}")
            ->where('ops.activities.0.admin_name', 'Kyaw Min'));
});

test('messages filter, search and open from a link', function () {
    $new = ContactMessage::factory()->create(['subject' => 'Billing question']);
    ContactMessage::factory()->read()->create(['subject' => 'Billing again']);
    ContactMessage::factory()->create(['subject' => 'Hello']);

    $this->actingAs($this->admin)
        ->get(route('admin.messages.index', ['status' => 'new', 'q' => 'billing', 'message' => $new->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Messages')
            ->where('filters', ['status' => 'new', 'q' => 'billing'])
            ->where('counts', ['all' => 3, 'new' => 2])
            ->has('messages.data', 1)
            ->where('messages.data.0.id', $new->id)
            ->where('openMessage.id', $new->id));
});

test('marking a message read is audited once', function () {
    $message = ContactMessage::factory()->create();

    $this->actingAs($this->admin)->patchJson(route('admin.messages.update', $message), ['status' => 'read'])->assertOk();
    $this->actingAs($this->admin)->patchJson(route('admin.messages.update', $message), ['status' => 'read'])->assertOk();
    $this->actingAs($this->admin)->patchJson(route('admin.messages.update', $message), ['status' => 'replied'])->assertUnprocessable();

    expect($message->fresh()->status)->toBe(ContactMessageStatus::Read)
        ->and(AdminActivityLog::query()->sole()->action)->toBe('message.status_changed');
});

test('transactions list the ledger and payments with filters', function () {
    $user = User::factory()->create(['name' => 'Thiri Aung']);
    app(CreditLedger::class)->grant($user, 20);
    app(CreditLedger::class)->adjust($user, -2, $this->admin, 'Correction');
    $other = User::factory()->create();
    app(CreditLedger::class)->grant($other, 20);
    Payment::factory()->for($user)->failed()->create();
    Payment::factory()->for($other)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index', ['q' => 'thiri', 'type' => 'admin_adjustment']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Transactions')
            ->where('filters.tab', 'ledger')
            ->has('ledger.data', 1)
            ->where('ledger.data.0.amount', -2)
            ->where('ledger.data.0.admin_name', 'Kyaw Min')
            ->where('ledger.data.0.user_label', "Thiri Aung (#{$user->id})")
            ->has('payments.data', 1)
            ->where('payments.data.0.status', 'failed'));
});

test('deleted accounts are labelled and listed as not linkable', function () {
    Queue::fake();
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 5);
    app(DeleteAccount::class)->handle($user);

    $this->actingAs($this->admin)
        ->get(route('admin.transactions.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ledger.data.0.type', 'account_deletion_forfeit')
            ->where('ledger.data.0.user_label', "Deleted user (#{$user->id})")
            ->where('deletedUserIds', [$user->id]));
});
