<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\ReservationService;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\GenerationEvents;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('a guest is sent to sign in', function () {
    $this->get(route('generate'))->assertRedirect(route('login'));
});

test('the page has the active templates, the tones, the cost and no system prompt', function () {
    $user = User::factory()->unverified()->create();
    $template = Template::factory()->create(['system_prompt' => 'SECRET PROMPT']);
    Template::factory()->create(['is_active' => false]);
    SystemTone::factory()->create(['name' => 'Professional', 'style_instructions' => 'SECRET STYLE']);
    CustomTone::factory()->for($user)->create(['name' => 'Mine']);
    CustomTone::factory()->create(['name' => 'Not mine']);

    $response = $this->actingAs($user)->get(route('generate', ['template' => $template->slug]));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('user/Generate')
        ->has('categories', 1)
        ->has('options.templates', 1)
        ->where('options.systemTones.0.name', 'Professional')
        ->has('options.customTones', 1)
        ->where('options.customTones.0.name', 'Mine')
        ->where('options.models', [])
        ->where('options.generationCost', 1)
        ->where('options.promptMaxLength', 2000)
        ->where('selectedTemplateId', $template->id)
        ->where('outputOwner', null)
        ->where('ownerContent', null));
    expect($response->getContent())->not->toContain('SECRET');
});

test('an unknown template link selects nothing', function () {
    $this->actingAs(User::factory()->create())->get(route('generate', ['template' => 'nope']))
        ->assertInertia(fn (Assert $page) => $page->where('selectedTemplateId', null));
});

test('the newest generation owns the output box, with its content only when Completed', function () {
    $content = Content::factory()->create(['content_html' => '<p>Saved</p>']);
    $user = $content->user;

    $this->actingAs($user)->get(route('generate'))->assertInertia(fn (Assert $page) => $page
        ->where('outputOwner.id', $content->generation_id)
        ->where('outputOwner.status', 'completed')
        ->where('ownerContent.id', $content->id)
        ->where('ownerContent.content_html', '<p>Saved</p>'));

    $newer = Generation::factory()->for($user)->streaming()->create(['created_at' => now()->addSecond()]);

    $this->get(route('generate'))->assertInertia(fn (Assert $page) => $page
        ->where('outputOwner.id', $newer->id)
        ->where('outputOwner.replay_available', true)
        ->where('ownerContent', null));
});

test('every signed-in page shares available credits and the active generation, without the prompt', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->grant($user, 5);
    $generation = Generation::factory()->for($user)->create(['prompt' => 'SECRET TOPIC']);
    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $generation, 1);
    });

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('credits.available', 4)
        ->where('generationTracking.active.id', $generation->id)
        ->where('generationTracking.active.status', 'queued')
        ->where('generationTracking.notices', [])
        ->where('maintenance.enabled', false));
    expect($response->getContent())->not->toContain('SECRET TOPIC');
});

test('a guest page shares no credits or generations', function () {
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->missing('credits')->missing('generationTracking')->has('maintenance.enabled'));
});

test('notices list only the own, recent, unacknowledged outcomes', function () {
    $content = Content::factory()->create();
    $user = $content->user;
    $ended = fn (GenerationStatus $status, array $attributes = []) => Generation::factory()->for($user)->ended($status)->create($attributes);
    $failed = $ended(GenerationStatus::Failed, ['ended_at' => now()->addSecond(), 'failure_code' => 'timeout']);
    $ended(GenerationStatus::Cancelled);
    $ended(GenerationStatus::Failed, ['outcome_acknowledged_at' => now()]);
    $ended(GenerationStatus::Failed, ['ended_at' => now()->subHours(25)]);
    Generation::factory()->ended(GenerationStatus::Failed)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('generationTracking.active', null)
        ->has('generationTracking.notices', 2)
        ->where('generationTracking.notices.0.content_id', $content->id)
        ->where('generationTracking.notices.1.id', $failed->id)
        ->where('generationTracking.notices.0.failure_message', null)
        ->where('generationTracking.notices.1.failure_message', GenerationEvents::failureMessage('timeout'))
        ->where('generationTracking.notices.1.content_id', null));
});
