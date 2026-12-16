<?php

use App\Models\User;

test('the theme is saved on the user and in the appearance cookie', function (string $theme) {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('appearance.update'), ['theme' => $theme])
        ->assertSessionHasNoErrors()
        ->assertCookie('appearance', $theme, false);

    expect($user->refresh()->theme)->toBe($theme);
})->with(['light', 'dark', 'system']);

test('an unknown theme is rejected', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('appearance.update'), ['theme' => 'purple'])->assertSessionHasErrors('theme');

    expect($user->refresh()->theme)->toBe('system');
});

test('an unverified user can save a theme', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->patch(route('appearance.update'), ['theme' => 'dark'])->assertSessionHasNoErrors();

    expect($user->refresh()->theme)->toBe('dark');
});

test('a guest cannot save a theme', function () {
    $this->patch(route('appearance.update'), ['theme' => 'dark'])->assertRedirect(route('login'));
});

test('the page uses the saved theme of a signed-in user over the cookie', function () {
    $user = User::factory()->create(['theme' => 'dark']);

    $this->actingAs($user)->withUnencryptedCookie('appearance', 'light')->get(route('settings.edit', ['tab' => 'appearance']))
        ->assertViewHas('appearance', 'dark');
});
