<?php

use App\Domain\Admin\Models\ErrorLog;
use App\Domain\Billing\CreditLedger;
use App\Domain\Billing\ReservationService;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Run\RunGeneration;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

/*
 * Admin content privacy (HLD G-9, A7, C9): no admin page, tab or prop, and no log line or error
 * record, ever contains a user's topic, title or generated text. The scan visits every admin GET
 * route the application registers, so a new admin page is covered without changing this test.
 */

const PRIVATE_TOPIC = 'Private topic 7741';
const PRIVATE_OUTPUT = 'Private output 7741';

beforeEach(function () {
    $provider = AiProvider::factory()->create(['driver' => 'gemini', 'credentials' => ['api_key' => 'fake-key']]);
    $this->model = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create();
    config(['ai.gemini.models' => [$this->model->model_id => ['max_output_tokens' => 100, 'thinking_level' => null]]]);
    $this->user = User::factory()->create();
    app(CreditLedger::class)->grant($this->user, 5);
    $this->admin = User::factory()->superAdmin()->create();
});

/** Gemini answers the next calls with these bodies and statuses, in order. */
function geminiAnswers(array ...$answers): void
{
    $sequence = Http::sequence();

    foreach ($answers as [$body, $status]) {
        $sequence->push($body, $status);
    }

    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
}

/** Runs a real generation of the user with the private topic. */
function privateGeneration(): Generation
{
    $user = test()->user;
    $generation = Generation::factory()->for($user)->create(['provider_model_id' => test()->model->id, 'prompt' => PRIVATE_TOPIC]);
    DB::transaction(function () use ($user, $generation) {
        [, $wallet] = app(ReservationService::class)->lockWallet($user);
        app(ReservationService::class)->reserve($wallet, $generation, 1);
    });

    app(RunGeneration::class)->run($generation->id);

    return $generation;
}

/** @return list<string> every admin page address, with each of its tabs */
function adminPageAddresses(User $user): array
{
    $tabs = [
        'admin/users/{user}' => ['overview', 'content', 'credits', 'activity', 'actions'],
        'admin/providers' => ['overview', 'configuration', 'monitoring'],
        'admin/activity-logs' => ['activity', 'errors'],
        'admin/transactions' => ['ledger', 'payments'],
        'admin/templates' => ['templates', 'categories'],
        'admin/settings' => ['general', 'registration', 'credits', 'email', 'maintenance'],
    ];

    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'admin'))
        ->flatMap(function (RoutingRoute $route) use ($tabs, $user) {
            $path = '/'.str_replace('{user}', (string) $user->id, $route->uri());

            return collect($tabs[$route->uri()] ?? [null])->map(fn (?string $tab) => $tab === null ? $path : "{$path}?tab={$tab}");
        })
        ->values()
        ->all();
}

test('no admin page or tab shows a user\'s topic, title or generated text', function () {
    $completed = 'data: '.json_encode(['candidates' => [['content' => ['parts' => [['text' => PRIVATE_OUTPUT]]], 'finishReason' => 'STOP']]])."\r\n\r\n";
    geminiAnswers([$completed, 200], [json_encode(['error' => ['code' => 500, 'message' => 'Internal error']]), 500]);
    privateGeneration();
    privateGeneration();

    // The pages are read as the server sends them; no SSR server is needed for that.
    config(['inertia.ssr.enabled' => false]);
    $addresses = adminPageAddresses($this->user);

    // The owner does see it, so its absence from admin pages means something.
    $this->actingAs($this->user)->get('/content')->assertSee(PRIVATE_TOPIC);

    expect($addresses)->toContain('/admin', "/admin/users/{$this->user->id}?tab=content", '/admin/activity-logs?tab=errors');

    foreach ($addresses as $address) {
        $body = $this->actingAs($this->admin)->get($address)->assertOk()->getContent();

        expect($body)->not->toContain(PRIVATE_TOPIC, $address)
            ->and($body)->not->toContain(PRIVATE_OUTPUT, $address);
    }
});

test('logs and error records of generations contain no topic or generated text', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    $completed = 'data: '.json_encode(['candidates' => [['content' => ['parts' => [['text' => PRIVATE_OUTPUT]]], 'finishReason' => 'STOP']]])."\r\n\r\n";
    geminiAnswers(
        [$completed, 200],
        [json_encode(['error' => ['code' => 400, 'message' => 'Request contains an invalid argument.']]), 400],
        [json_encode(['error' => ['code' => 500, 'message' => 'Internal error']]), 500],
    );
    privateGeneration();
    privateGeneration();
    privateGeneration();

    $records = ErrorLog::query()->get()->toJson();

    expect($logged)->not->toBeEmpty()
        ->and(implode("\n", $logged))->not->toContain(PRIVATE_TOPIC)->not->toContain(PRIVATE_OUTPUT)
        ->and(ErrorLog::query()->count())->toBeGreaterThan(0)
        ->and($records)->not->toContain(PRIVATE_TOPIC)->not->toContain(PRIVATE_OUTPUT);
});
