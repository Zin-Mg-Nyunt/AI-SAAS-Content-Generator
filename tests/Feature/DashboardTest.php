<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Content\Models\Content;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the dashboard shows the user\'s own numbers and recent content', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->adjust($user, 10, User::factory()->superAdmin()->create(), 'test');
    $done = Generation::factory()->for($user)->ended(GenerationStatus::Completed)->create();
    Generation::factory()->for($user)->ended(GenerationStatus::Failed)->create();
    app(CreditLedger::class)->debitForGeneration($user, $done->id, 1);
    Content::factory()->count(6)->for($user)->create();
    Content::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/Dashboard')
            ->where('stats.available_credits', 9)
            ->where('stats.reserved_credits', 0)
            ->where('stats.total_generations', 1)
            ->where('stats.credits_used_this_month', 1)
            ->has('recentContent', 5)
            ->has('quickGenerate.templates')
            ->where('quickGenerate.generationCost', 1)
            ->where('outputOwner.status', fn (string $status) => $status !== ''));
});
