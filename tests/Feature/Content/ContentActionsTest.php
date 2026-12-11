<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\StreamEventType;
use App\Models\User;

function turnMaintenanceOn(): void
{
    app(SettingsRepository::class)->update('maintenance', ['enabled' => true]);
}

test('only the owner can read, change, export or delete; others get 404, admins included', function (string $method, string $route) {
    $content = Content::factory()->create(['content_html' => '<p>secret</p>']);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->json($method, route($route, $content), ['content_html' => '<p>x</p>'])
        ->assertNotFound();

    expect($content->fresh()->content_html)->toBe('<p>secret</p>');
})->with([
    ['GET', 'content.show'],
    ['PATCH', 'content.update'],
    ['GET', 'content.export'],
    ['DELETE', 'content.destroy'],
]);

test('save cleans the HTML and updates the same record without touching credits', function () {
    $content = Content::factory()->create(['created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);

    $this->actingAs($content->user)
        ->patchJson(route('content.update', $content), ['content_html' => '<h2>New</h2><p onclick="x()">body</p><script>alert(1)</script>'])
        ->assertOk()
        ->assertJsonPath('content_html', '<h2>New</h2><p>body</p>');

    $content->refresh();
    expect(Content::query()->count())->toBe(1)
        ->and($content->content_text)->toBe("New\n\nbody")
        ->and($content->updated_at->gt($content->created_at))->toBeTrue()
        ->and($content->user->creditTransactions()->count())->toBe(0);
});

test('save refuses content that is missing, empty after cleaning or too large', function (Closure $html) {
    config(['content.max_html_bytes' => 100, 'content.max_html_tags' => 6]);
    $content = Content::factory()->create(['content_html' => '<p>old</p>']);

    $this->actingAs($content->user)
        ->patchJson(route('content.update', $content), ['content_html' => $html()])
        ->assertJsonValidationErrors('content_html');

    expect($content->fresh()->content_html)->toBe('<p>old</p>');
})->with([
    'missing' => [fn () => null],
    'nothing left' => [fn () => '<script>alert(1)</script><p></p>'],
    'too many bytes' => [fn () => '<p>'.str_repeat('a', 100).'</p>'],
    'too many tags' => [fn () => str_repeat('<ul><li>', 4)],
]);

test('saves are limited per minute', function () {
    config(['content.saves_per_minute' => 1]);
    $content = Content::factory()->create();
    $this->actingAs($content->user);

    $this->patchJson(route('content.update', $content), ['content_html' => '<p>a</p>'])->assertOk();
    $this->patchJson(route('content.update', $content), ['content_html' => '<p>b</p>'])->assertTooManyRequests();
});

test('maintenance blocks save and delete for a user but not reading or export', function () {
    $content = Content::factory()->create(['content_html' => '<p>old</p>']);
    turnMaintenanceOn();
    $this->actingAs($content->user);

    $this->patchJson(route('content.update', $content), ['content_html' => '<p>new</p>'])->assertStatus(423)->assertJsonPath('code', 'maintenance');
    $this->deleteJson(route('content.destroy', $content))->assertStatus(423);
    $this->get(route('content.show', $content))->assertOk();
    $this->get(route('content.export', $content))->assertOk();

    expect($content->fresh()->content_html)->toBe('<p>old</p>');
});

test('the superadmin can still save during maintenance', function () {
    $admin = User::factory()->superAdmin()->create();
    $content = Content::factory()->create();
    $content->forceFill(['user_id' => $admin->id])->save();
    turnMaintenanceOn();

    $this->actingAs($admin)->patchJson(route('content.update', $content), ['content_html' => '<p>new</p>'])->assertOk();
});

test('export downloads plain text named after the prompt and date', function () {
    $content = Content::factory()->create([
        'title' => 'Cold Brew launch!',
        'content_html' => '<h2>News</h2><ul><li><p>one</p></li></ul>',
        'created_at' => '2026-11-24 09:00:00',
    ]);

    $response = $this->actingAs($content->user)->get(route('content.export', $content));

    $response->assertOk()->assertDownload('cold-brew-launch-2026-11-24.txt');
    expect($response->headers->get('Content-Type'))->toBe('text/plain; charset=UTF-8')
        ->and($response->streamedContent())->toBe("## News\n\n- one\n");
});

test('a title with nothing to build a name from still gets a file name', function () {
    $content = Content::factory()->create(['title' => '★★★', 'created_at' => '2026-11-24 09:00:00']);

    $this->actingAs($content->user)->get(route('content.export', $content))->assertDownload('content-2026-11-24.txt');
});

test('delete removes the content, the prompt and the replayable text', function () {
    $content = Content::factory()->create();
    $generation = $content->generation;
    $generation->chunks()->create(['seq' => 1, 'type' => StreamEventType::Chunk, 'payload' => 'secret']);
    $other = Content::factory()->create();

    $this->actingAs($content->user)->deleteJson(route('content.destroy', $content))->assertNoContent();

    expect($content->fresh())->toBeNull()
        ->and($generation->fresh()->getAttribute('prompt'))->toBe('')
        ->and($generation->chunks()->count())->toBe(0)
        ->and($other->fresh())->not->toBeNull()
        ->and($other->generation->getAttribute('prompt'))->not->toBe('');
});
