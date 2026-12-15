<?php

use App\Domain\Billing\CreditLedger;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Domain\Catalog\Models\TemplateCategory;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\OutputLengths;
use App\Domain\Generation\PromptBuilder;
use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use App\Models\User;
use Database\Seeders\TemplateSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/* Users choose Short, Medium or Long; each template decides which and how much (D-071). */

beforeEach(function () {
    Queue::fake();
    config(['ai.gemini.models' => ['model-a' => ['max_output_tokens' => 1024]]]);
    $provider = AiProvider::factory()->create(['driver' => 'gemini', 'credentials' => ['api_key' => 'fake-key']]);
    $this->model = AiProviderModel::factory()->for($provider, 'provider')->withLimits()->create(['model_id' => 'model-a']);
    $this->user = User::factory()->create();
    app(CreditLedger::class)->grant($this->user, 5);
});

function templateIn(string $categorySlug, string $slug): Template
{
    $category = TemplateCategory::factory()->create(['slug' => $categorySlug]);

    return Template::factory()->create(['category_id' => $category->id, 'slug' => $slug]);
}

function startWithLength(Template $template, ?string $length, string $language = 'en'): TestResponse
{
    return test()->actingAs(test()->user)->postJson(route('generations.store'), [
        'template_id' => $template->id,
        'prompt' => 'A blue mug',
        'tone_type' => 'system',
        'tone_id' => SystemTone::factory()->create()->id,
        'language' => $language,
        'model_id' => test()->model->id,
        'output_length' => $length,
        'client_request_id' => (string) Str::uuid(),
    ]);
}

it('offers no Short for blog and e-commerce, and all three for social media', function () {
    $values = fn (string $template, string $category) => array_column(OutputLengths::options($template, $category), 'value');

    expect($values('my-new-template', 'blog'))->toBe(['medium', 'long'])
        ->and($values('my-new-template', 'e-commerce'))->toBe(['medium', 'long'])
        ->and($values('my-new-template', 'social-media'))->toBe(['short', 'medium', 'long'])
        ->and($values('my-new-template', 'a-new-category'))->toBe(['short', 'medium', 'long']);
});

it('keeps the config complete: Medium in every row, and only slugs that exist', function () {
    $this->seed(TemplateSeeder::class);
    $config = config('output_lengths');

    foreach ([$config['default'], ...array_values($config['categories']), ...array_values($config['templates'])] as $row) {
        expect($row)->toHaveKey('medium')->and(array_diff(array_keys($row), ['short', 'medium', 'long']))->toBe([]);
    }

    expect(array_diff(array_keys($config['templates']), Template::query()->pluck('slug')->all()))->toBe([])
        ->and(array_diff(array_keys($config['categories']), TemplateCategory::query()->pluck('slug')->all()))->toBe([]);

    Template::query()->with('category')->whereHas('category', fn ($query) => $query->whereIn('slug', ['blog', 'e-commerce']))->get()
        ->each(fn (Template $template) => expect(array_column(OutputLengths::options($template->slug, $template->category->slug), 'value'))->toBe(['medium', 'long']));
});

it('leaves the length to the user: no seeded prompt or description fixes one', function () {
    $this->seed(TemplateSeeder::class);
    $number = '(\d+|two|three|four|five|six|seven|eight|nine|ten|fifteen|twenty)';

    Template::query()->get()->each(function (Template $template) use ($number) {
        // Limits a platform sets for one headline or title are not the output length.
        $prompt = preg_replace('/(under|at most) \d+ characters/', '', $template->system_prompt);

        expect($prompt)->not->toMatch("/\b{$number}\b(?! (groups|labelled parts))/i")
            ->and($template->description)->not->toMatch("/\b{$number}\b/i");
    });
});

it('sends each template with its lengths to the Generate page', function () {
    templateIn('blog', 'blog-outline');

    $this->actingAs($this->user)->get(route('generate'))->assertInertia(fn (Assert $page) => $page
        ->where('options.templates.0.lengths', [
            ['value' => 'medium', 'amount' => '4–5 sections'],
            ['value' => 'long', 'amount' => '7–9 sections'],
        ]));
});

it('needs a length that the template offers, before reserving credit', function (?string $length) {
    startWithLength(templateIn('blog', 'any'), $length)->assertJsonValidationErrorFor('output_length');

    expect(Generation::query()->count())->toBe(0)
        ->and($this->user->wallet->fresh()->reserved)->toBe(0);
})->with([null, 'short', 'huge']);

it('freezes the target in the snapshot and tells the AI model', function () {
    startWithLength(templateIn('blog', 'any'), 'long')->assertStatus(202);
    config(['output_lengths.categories.blog.long' => 'changed later']);

    $generation = Generation::query()->sole();
    $text = app(PromptBuilder::class)->build($generation)->systemText;

    expect($generation->snapshot['output_length'])->toBe(['value' => 'long', 'amount' => '1,000–1,400 words'])
        ->and($text)->toContain("## Output length: Long\nTarget: 1,000–1,400 words.")
        ->not->toContain('Burmese is written without spaces');
});

it('explains word targets for Burmese output', function () {
    startWithLength(templateIn('blog', 'any'), 'medium', 'my')->assertStatus(202);

    expect(app(PromptBuilder::class)->build(Generation::query()->sole())->systemText)->toContain('Burmese is written without spaces');
});

it('still builds the prompt of a generation started before lengths existed', function () {
    expect(app(PromptBuilder::class)->build(Generation::factory()->create())->systemText)->not->toContain('## Output length');
});
