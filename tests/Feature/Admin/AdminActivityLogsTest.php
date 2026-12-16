<?php

use App\Domain\Admin\AdminAudit;
use App\Domain\Admin\Models\ErrorLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Kyaw Min']);
});

function errorGroup(array $attributes = []): ErrorLog
{
    return ErrorLog::query()->create([
        'level' => 'error',
        'category' => 'app',
        'fingerprint' => hash('sha256', uniqid('', true)),
        'message' => 'Something failed',
        'context' => ['code' => 500, 'extra' => ['a' => 1]],
        'first_seen' => now(),
        'last_seen' => now(),
        'count' => 3,
        ...$attributes,
    ]);
}

test('only the superadmin reads the activity logs', function () {
    $this->get('/admin/activity-logs')->assertRedirect();
    $this->actingAs(User::factory()->create())->get('/admin/activity-logs')->assertForbidden();
});

test('both tabs show real records', function () {
    app(AdminAudit::class)->record($this->admin, 'settings.updated', 'settings', null, ['signup_bonus' => 5], ['signup_bonus' => 10]);
    app(AdminAudit::class)->record(null, 'two_factor.reset', 'user', $this->admin->id);
    errorGroup(['alerts_sent' => 1]);

    $this->actingAs($this->admin)
        ->get('/admin/activity-logs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ActivityLogs')
            ->has('logs.data', 2)
            ->where('logs.data.0.admin_name', 'Server command')
            ->where('logs.data.1.target_label', 'Site settings')
            ->where('logs.data.1.after.signup_bonus', 10)
            ->where('errors.data.0.alert_sent', true)
            ->where('errors.data.0.context.extra', '{"a":1}')
            ->where('options.admins', ['Kyaw Min', 'Server command']));
});

test('activity entries filter by admin, action, target and day', function () {
    app(AdminAudit::class)->record($this->admin, 'settings.updated', 'settings');
    app(AdminAudit::class)->record(null, 'two_factor.reset', 'user', $this->admin->id);

    foreach (['admin=Kyaw+Min', 'action=settings.updated', 'target=settings'] as $query) {
        $this->actingAs($this->admin)->get("/admin/activity-logs?{$query}")
            ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.action', 'settings.updated'));
    }

    $this->actingAs($this->admin)->get('/admin/activity-logs?admin=Server+command')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.action', 'two_factor.reset'));
    $this->actingAs($this->admin)->get('/admin/activity-logs?to=2000-01-01')
        ->assertInertia(fn (Assert $page) => $page->has('logs.data', 0));
});

test('system errors filter by level, category, critical only and day', function () {
    errorGroup(['level' => 'warning', 'category' => 'auth']);
    errorGroup(['level' => 'critical', 'category' => 'payment']);
    errorGroup(['last_seen' => now()->subDays(10)]);

    $count = fn (string $query, int $rows) => $this->actingAs($this->admin)->get("/admin/activity-logs?tab=errors&{$query}")
        ->assertInertia(fn (Assert $page) => $page->has('errors.data', $rows));

    $count('', 3);
    $count('level=warning', 1);
    $count('category=payment', 1);
    $count('critical=1', 1);
    $count('from='.now()->toDateString(), 2);
    $count('level=nonsense', 3);
});
