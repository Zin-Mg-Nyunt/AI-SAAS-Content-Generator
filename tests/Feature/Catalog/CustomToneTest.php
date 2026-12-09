<?php

use App\Domain\Catalog\ManageCustomTones;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\UserToneCache;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

function toneData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Warm and friendly',
        'description' => 'Our newsletter voice',
        'sample_content' => str_repeat('A short friendly sentence. ', 3),
    ], $overrides);
}

test('a user creates a tone, and the tone belongs to them', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('tones.store'), toneData())->assertSessionHasNoErrors();

    $tone = CustomTone::sole();
    expect($tone->user_id)->toBe($user->id)
        ->and($tone->name)->toBe('Warm and friendly');
});

test('an unverified user can manage tones', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->post(route('tones.store'), toneData())->assertSessionHasNoErrors();

    expect(CustomTone::count())->toBe(1);
});

test('the fields follow the HLD limits', function (array $override, string $field) {
    $this->actingAs(User::factory()->create())->post(route('tones.store'), toneData($override))
        ->assertSessionHasErrors($field);

    expect(CustomTone::count())->toBe(0);
})->with([
    'name missing' => [['name' => ''], 'name'],
    'name over 60' => [['name' => str_repeat('a', 61)], 'name'],
    'sample under 50' => [['sample_content' => str_repeat('a', 49)], 'sample_content'],
    'sample over 3000' => [['sample_content' => str_repeat('a', 3001)], 'sample_content'],
    'description over 300' => [['description' => str_repeat('a', 301)], 'description'],
]);

test('the description is optional and the limits are accepted at the edges', function () {
    $this->actingAs(User::factory()->create())->post(route('tones.store'), toneData([
        'name' => str_repeat('a', 60),
        'sample_content' => str_repeat('a', 3000),
        'description' => null,
    ]))->assertSessionHasNoErrors();

    expect(CustomTone::sole()->description)->toBeNull();
});

test('names are unique per user regardless of case, but not across users', function () {
    $user = User::factory()->create();
    CustomTone::factory()->for($user)->create(['name' => 'Warm']);

    $this->actingAs($user)->post(route('tones.store'), toneData(['name' => 'WARM']))->assertSessionHasErrors('name');

    $this->actingAs(User::factory()->create())->post(route('tones.store'), toneData(['name' => 'Warm']))
        ->assertSessionHasNoErrors();

    expect(CustomTone::count())->toBe(2);
});

test('the 21st tone is refused', function () {
    $user = User::factory()->create();
    CustomTone::factory()->for($user)->count(ManageCustomTones::MAX_PER_USER)->sequence(fn ($s) => ['name' => "Tone {$s->index}"])->create();

    $this->actingAs($user)->post(route('tones.store'), toneData())->assertSessionHasErrors('limit');

    expect($user->customTones()->count())->toBe(20);
});

test('deleting a tone frees a place under the limit', function () {
    $user = User::factory()->create();
    $tones = CustomTone::factory()->for($user)->count(20)->sequence(fn ($s) => ['name' => "Tone {$s->index}"])->create();

    $this->actingAs($user)->delete(route('tones.destroy', $tones->first()))->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route('tones.store'), toneData())->assertSessionHasNoErrors();

    expect($user->customTones()->count())->toBe(20);
});

test('the limit is checked under the user lock', function () {
    $user = User::factory()->create();
    CustomTone::factory()->for($user)->count(19)->sequence(fn ($s) => ['name' => "Tone {$s->index}"])->create();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(ManageCustomTones::class)->create($user, toneData());

    $lock = collect($queries)->search(fn (string $sql) => str_contains($sql, 'from `users`') && str_contains($sql, 'for update'));
    $count = collect($queries)->search(fn (string $sql) => str_contains($sql, 'count(*)') && str_contains($sql, 'custom_tones'));

    expect($lock)->not->toBeFalse()->and($count)->not->toBeFalse()->and($lock)->toBeLessThan($count);
});

test('a user edits their tone, keeping its own name', function () {
    $user = User::factory()->create();
    $tone = CustomTone::factory()->for($user)->create(['name' => 'Warm']);

    $this->actingAs($user)->put(route('tones.update', $tone), toneData(['name' => 'Warm', 'description' => 'New']))
        ->assertSessionHasNoErrors();

    expect($tone->refresh()->description)->toBe('New');
});

test('renaming a tone to another of the same user is refused', function () {
    $user = User::factory()->create();
    CustomTone::factory()->for($user)->create(['name' => 'One']);
    $two = CustomTone::factory()->for($user)->create(['name' => 'Two']);

    $this->actingAs($user)->put(route('tones.update', $two), toneData(['name' => 'one']))->assertSessionHasErrors('name');
});

test('another user cannot see, edit or delete a tone', function () {
    $owner = User::factory()->create();
    $tone = CustomTone::factory()->for($owner)->create(['name' => 'Mine']);
    $intruder = User::factory()->create();

    $this->actingAs($intruder)->put(route('tones.update', $tone), toneData())->assertNotFound();
    $this->actingAs($intruder)->delete(route('tones.destroy', $tone))->assertNotFound();
    $this->actingAs($intruder)->get(route('tones.index'))
        ->assertInertia(fn ($page) => $page->where('customTones', []));

    expect($tone->refresh()->name)->toBe('Mine');
});

test('a guest is sent to sign in', function () {
    $this->post(route('tones.store'), toneData())->assertRedirect(route('login'));
});

test('the page lists system tones that are active and the user tones, with the limits', function () {
    $user = User::factory()->create();
    SystemTone::factory()->create(['name' => 'Formal', 'sort_order' => 1]);
    SystemTone::factory()->create(['name' => 'Hidden', 'is_active' => false]);
    CustomTone::factory()->for($user)->create(['name' => 'Mine']);

    $this->actingAs($user)->get(route('tones.index'))->assertInertia(fn ($page) => $page
        ->component('user/Tones')
        ->has('systemTones', 1)
        ->where('systemTones.0.name', 'Formal')
        ->missing('systemTones.0.style_instructions')
        ->has('customTones', 1)
        ->where('customTones.0.name', 'Mine')
        ->where('limits.maxTones', 20)
        ->where('limits.sampleMin', 50));
});

test('the user tone cache is filled and cleared on every change', function () {
    $user = User::factory()->create();
    $key = UserToneCache::key($user->id);

    $this->actingAs($user)->get(route('tones.index'));
    expect(Cache::has($key))->toBeTrue();

    $this->actingAs($user)->post(route('tones.store'), toneData());
    expect(Cache::has($key))->toBeFalse();

    $this->actingAs($user)->get(route('tones.index'));
    $tone = CustomTone::sole();
    expect(Cache::has($key))->toBeTrue();

    $this->actingAs($user)->put(route('tones.update', $tone), toneData(['name' => 'Renamed']));
    expect(Cache::has($key))->toBeFalse();

    $this->actingAs($user)->get(route('tones.index'));
    $this->actingAs($user)->delete(route('tones.destroy', $tone));
    expect(Cache::has($key))->toBeFalse();
});

test('a failed change keeps the cache', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('tones.index'));

    $this->actingAs($user)->post(route('tones.store'), toneData(['name' => '']));

    expect(Cache::has(UserToneCache::key($user->id)))->toBeTrue();
});
