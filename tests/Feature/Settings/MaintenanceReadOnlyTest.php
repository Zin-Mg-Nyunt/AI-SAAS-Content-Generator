<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Content\Models\Content;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Aye']);
    $this->admin = User::factory()->superAdmin()->create(['name' => 'Boss']);
    $this->maintenance = fn (bool $enabled = true) => app(SettingsRepository::class)->update('maintenance', ['enabled' => $enabled, 'message' => 'Back at 14:00.']);
});

function newTone(): array
{
    return ['name' => 'Warm', 'description' => null, 'sample_content' => str_repeat('A short friendly sentence. ', 3)];
}

test('during maintenance an ordinary user cannot change their profile or tones, and sees the message', function () {
    ($this->maintenance)();

    $this->actingAs($this->user)->patch(route('profile.update'), ['name' => 'New'])->assertRedirect();
    $this->actingAs($this->user)->post(route('tones.store'), newTone())->assertRedirect();

    expect($this->user->fresh()->name)->toBe('Aye')->and(CustomTone::query()->count())->toBe(0);

    $this->actingAs($this->user)->patchJson(route('profile.update'), ['name' => 'New'])
        ->assertStatus(423)->assertExactJson(['code' => 'maintenance', 'message' => 'Back at 14:00.']);
    $this->actingAs($this->user)->postJson(route('tones.store'), newTone())->assertStatus(423);
    $this->actingAs($this->user)->postJson(route('email-change.store'), ['email' => 'new@example.com'])->assertStatus(423);
});

test('the toast reaches an ordinary page request', function () {
    ($this->maintenance)();

    $response = $this->actingAs($this->user)->from(route('tones.index'))->post(route('tones.store'), newTone());

    $response->assertRedirect(route('tones.index'));
    expect(session('inertia.flash_data') ?? session()->all())->toContain(['type' => 'error', 'message' => 'Back at 14:00.']);
});

test('during maintenance an ordinary user keeps reading, copying, exporting and signing out', function () {
    ($this->maintenance)();
    $content = Content::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->get(route('dashboard'))->assertOk();
    $this->actingAs($this->user)->get(route('content.index'))->assertOk();
    $this->actingAs($this->user)->getJson(route('content.show', $content))->assertOk();
    $this->actingAs($this->user)->get(route('content.export', $content))->assertOk();
    $this->actingAs($this->user)->get(route('billing'))->assertOk();
    $this->actingAs($this->user)->get(route('tones.index'))->assertOk();
    $this->actingAs($this->user)->patch(route('appearance.update'), ['theme' => 'dark'])->assertRedirect();
    $this->actingAs($this->user)->post(route('logout'))->assertRedirect();
});

test('during maintenance saving, deleting and starting a generation or purchase are refused with 423', function () {
    ($this->maintenance)();
    $content = Content::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user)->patchJson(route('content.update', $content), ['content_html' => '<p>x</p>'])->assertStatus(423);
    $this->actingAs($this->user)->deleteJson(route('content.destroy', $content))->assertStatus(423);
    $this->actingAs($this->user)->postJson(route('generations.store'), [])->assertStatus(423)->assertJsonPath('code', 'maintenance');
    $this->actingAs($this->user)->postJson(route('billing.checkout'), [])->assertStatus(423)->assertJsonPath('code', 'maintenance');

    expect(Content::query()->whereKey($content->id)->exists())->toBeTrue();
});

test('the superadmin keeps their own features during maintenance, except buying credits', function () {
    ($this->maintenance)();

    $this->actingAs($this->admin)->patch(route('profile.update'), ['name' => 'Boss 2'])->assertRedirect('/settings?tab=profile');
    $this->actingAs($this->admin)->post(route('tones.store'), newTone())->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.settings.show'))->assertOk();

    expect($this->admin->fresh()->name)->toBe('Boss 2')->and(CustomTone::query()->count())->toBe(1);

    $this->actingAs($this->admin)->postJson(route('billing.checkout'), [])->assertStatus(423)->assertJsonPath('code', 'maintenance');
});

test('with maintenance off nothing is refused', function () {
    ($this->maintenance)(false);

    $this->actingAs($this->user)->patch(route('profile.update'), ['name' => 'New'])->assertRedirect('/settings?tab=profile');
    $this->actingAs($this->user)->post(route('tones.store'), newTone())->assertRedirect();

    expect($this->user->fresh()->name)->toBe('New')->and(CustomTone::query()->count())->toBe(1);
});

test('the Stripe webhook and the account-security routes are outside the read-only rule', function () {
    ($this->maintenance)();

    expect(Route::getRoutes()->getByName('stripe.webhook')->gatherMiddleware())->not->toContain('maintenance-readonly');

    foreach (['logout', 'verification.send', 'password.update', 'password.email', 'email-change.apply', 'email-change.confirm', 'user-password.setup'] as $name) {
        $route = Route::getRoutes()->getByName($name);

        if ($route !== null) {
            expect($route->gatherMiddleware())->not->toContain('maintenance-readonly', "route {$name}");
        }
    }
});
