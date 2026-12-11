<?php

use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Content\Models\Content;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function contentFor(User $user, array $attributes = []): Content
{
    $content = Content::factory()->create($attributes);
    $content->generation->forceFill(['user_id' => $user->id])->save();
    $content->forceFill(['user_id' => $user->id])->save();

    return $content;
}

/** @return list<string> titles shown for the query */
function historyTitles(User $user, array $query): array
{
    $props = test()->actingAs($user)->get(route('content.index', $query))->assertOk()->viewData('page')['props'];

    return array_column($props['contents']['data'], 'title');
}

test('a guest is sent to sign in', function () {
    $this->get(route('content.index'))->assertRedirect();
});

test('history lists only the own content, newest first, 20 per page', function () {
    $user = User::factory()->create();
    foreach (range(1, 21) as $number) {
        contentFor($user, ['title' => "Item {$number}", 'created_at' => now()->subMinutes(30 - $number)]);
    }
    contentFor(User::factory()->create(), ['title' => 'Someone else']);

    $this->actingAs($user)->get(route('content.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('user/ContentHistory')
        ->where('hasContent', true)
        ->where('contents.total', 21)
        ->has('contents.data', 20)
        ->where('contents.data.0.title', 'Item 21')
        ->has('contents.data.0', fn (Assert $row) => $row
            ->hasAll(['id', 'title', 'template', 'tone', 'language', 'snippet', 'created_at', 'updated_at'])
            ->missingAll(['content_html', 'content_text'])));
});

test('a user without content gets an empty history', function () {
    $this->actingAs(User::factory()->create())->get(route('content.index'))->assertInertia(fn (Assert $page) => $page
        ->where('hasContent', false)->has('contents.data', 0)->has('options.templates', 0)->has('options.tones', 0));
});

test('search matches the prompt and the text, ignoring case, with wildcards taken literally', function (string $query, array $expected) {
    $user = User::factory()->create();
    contentFor($user, ['title' => 'Cold Brew launch', 'content_text' => 'Arrives Friday', 'created_at' => now()->subMinute()]);
    contentFor($user, ['title' => 'ကော်ဖီ ကြော်ငြာ', 'content_text' => '100% arabica']);

    expect(historyTitles($user, ['q' => $query]))->toBe($expected);
})->with([
    'prompt' => ['cold brew', ['Cold Brew launch']],
    'text' => ['FRIDAY', ['Cold Brew launch']],
    'burmese' => ['ကြော်ငြာ', ['ကော်ဖီ ကြော်ငြာ']],
    'percent' => ['100%', ['ကော်ဖီ ကြော်ငြာ']],
    'underscore is not a wildcard' => ['Cold_Brew', []],
]);

test('template, tone and inclusive date filters combine', function () {
    $user = User::factory()->create();
    $match = [
        'template_snapshot' => ['id' => 7, 'name' => 'Email'],
        'tone_snapshot' => ['type' => 'custom', 'id' => 3, 'name' => 'Mine'],
        'created_at' => '2026-11-10 23:59:00',
    ];
    contentFor($user, [...$match, 'title' => 'match']);
    contentFor($user, [...$match, 'title' => 'other template', 'template_snapshot' => ['id' => 8, 'name' => 'Post']]);
    contentFor($user, [...$match, 'title' => 'same tone id, system', 'tone_snapshot' => ['type' => 'system', 'id' => 3, 'name' => 'Pro']]);
    contentFor($user, [...$match, 'title' => 'next day', 'created_at' => '2026-11-11 00:00:00']);

    expect(historyTitles($user, ['template' => '7', 'tone' => 'custom:3', 'from' => '2026-11-10', 'to' => '2026-11-10']))->toBe(['match']);
});

test('an invalid filter from the address bar is ignored', function () {
    $user = User::factory()->create();
    contentFor($user, ['title' => 'kept']);

    expect(historyTitles($user, ['template' => 'abc', 'tone' => 'x:1', 'from' => '2026-13-40', 'q' => ['a']]))->toBe(['kept']);
});

test('filter options and rows say whether a template or tone is still available', function () {
    $user = User::factory()->create();
    $template = Template::factory()->create();
    $tone = CustomTone::factory()->for($user)->create();
    contentFor($user, [
        'template_snapshot' => ['id' => $template->id, 'name' => 'Kept', 'icon' => 'Mail', 'category' => 'Email'],
        'tone_snapshot' => ['type' => 'custom', 'id' => $tone->id, 'name' => 'Mine'],
    ]);
    $tone->delete();

    $this->actingAs($user)->get(route('content.index'))->assertInertia(fn (Assert $page) => $page
        ->where('options.templates.0', ['value' => (string) $template->id, 'label' => 'Kept', 'available' => true])
        ->where('options.tones.0.available', false)
        ->where('contents.data.0.template', ['name' => 'Kept', 'icon' => 'Mail', 'category' => 'Email', 'available' => true])
        ->where('contents.data.0.tone', ['name' => 'Mine', 'type' => 'custom', 'available' => false]));
});

test('the detail page shows one own item', function () {
    $user = User::factory()->unverified()->create();
    $content = contentFor($user, ['content_html' => '<p>Hi</p>']);

    $this->actingAs($user)->get(route('content.show', $content))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('user/ContentDetail')
        ->where('content.id', $content->id)
        ->where('content.content_html', '<p>Hi</p>'));
});

test('list rows carry a 200-character snippet, never the full text, so the page stays small', function () {
    $user = User::factory()->create();
    $long = str_repeat('Long article text with မြန်မာ words. ', 5000);
    foreach (range(1, 20) as $number) {
        contentFor($user, ['content_text' => $long, 'content_html' => "<p>{$long}</p>"]);
    }

    $response = $this->actingAs($user)->get(route('content.index'))->assertOk();
    $props = $response->viewData('page')['props'];

    expect(mb_strlen($props['contents']['data'][0]['snippet']))->toBeLessThanOrEqual(203)
        ->and($props['contents']['data'][0]['snippet'])->toStartWith('Long article text')
        ->and(strlen(json_encode($props)))->toBeLessThan(50_000);
});

test('a JSON request to the show route returns the full text for Copy, owner only and never cached', function () {
    $user = User::factory()->create();
    $content = contentFor($user, ['content_html' => '<p>Full <strong>text</strong></p>', 'content_text' => 'Full text']);

    $this->actingAs($user)->getJson(route('content.show', $content))
        ->assertOk()
        ->assertExactJson(['id' => $content->id, 'content_html' => '<p>Full <strong>text</strong></p>', 'content_text' => 'Full text'])
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($this->actingAs($user)->getJson(route('content.show', $content))->headers->get('Vary'))->toContain('Accept');

    $this->actingAs(User::factory()->create())->getJson(route('content.show', $content))->assertNotFound();
    $this->actingAs(User::factory()->superAdmin()->create())->getJson(route('content.show', $content))->assertNotFound();
});

test('an Inertia visit to the show route still gets the detail page, not the Copy JSON', function () {
    $user = User::factory()->create();
    $content = contentFor($user);

    $this->actingAs($user)
        ->get(route('content.show', $content), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()), 'Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('component', 'user/ContentDetail');
});

test('filter options use the newest name of a renamed template, once per id, without reading content text', function () {
    $user = User::factory()->create();
    $template = Template::factory()->create();
    contentFor($user, ['template_snapshot' => ['id' => $template->id, 'name' => 'Old name'], 'created_at' => now()->subDays(2)]);
    contentFor($user, ['template_snapshot' => ['id' => $template->id, 'name' => 'New name'], 'created_at' => now()->subDay()]);
    contentFor($user, ['template_snapshot' => ['id' => 999_999, 'name' => 'Deleted template'], 'created_at' => now()->subDays(3)]);
    contentFor(User::factory()->create(), ['template_snapshot' => ['id' => 888_888, 'name' => 'Someone else']]);

    DB::enableQueryLog();

    $this->actingAs($user)->get(route('content.index'))->assertInertia(fn (Assert $page) => $page
        ->where('options.templates', [
            ['value' => '999999', 'label' => 'Deleted template', 'available' => false],
            ['value' => (string) $template->id, 'label' => 'New name', 'available' => true],
        ]));

    $optionQueries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, '_snapshot') && str_contains($sql, 'group by'));

    expect($optionQueries)->toHaveCount(2)
        ->and($optionQueries->implode(' '))->not->toContain('content_text')->not->toContain('content_html');
});

test('the number of option queries does not grow with the history', function () {
    $user = User::factory()->create();
    $count = function () use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get(route('content.index'))->assertOk();

        return count(DB::getQueryLog());
    };

    contentFor($user);
    $count(); // Fills the settings cache, read on every page.
    $few = $count();

    foreach (range(1, 15) as $ignored) {
        contentFor($user);
    }

    expect($count())->toBe($few);
});
