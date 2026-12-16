<?php

use App\Domain\Providers\Models\AiProvider;
use App\Domain\Providers\Models\AiProviderModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const RPM = 'Requests per minute (RPM), from AI Studio';
const TPM = 'Tokens per minute (TPM), from AI Studio';
const RPD = 'Requests per day (RPD), from AI Studio';
const TEST_NOW = 'Test the connection now? This sends one small request to Gemini.';

test('it creates the provider, stores the key encrypted, and turns generation on', function () {
    $this->artisan('app:setup-provider')
        ->expectsQuestion('Gemini API key', 'test-key-123')
        ->expectsQuestion(RPM, '15')
        ->expectsQuestion(TPM, '250,000')
        ->expectsQuestion(RPD, '1000')
        ->expectsConfirmation(TEST_NOW, 'no')
        ->doesntExpectOutputToContain('test-key-123')
        ->assertSuccessful();

    $model = AiProviderModel::query()->where('model_id', config('ai.gemini.default_model'))->sole();

    expect($model->only(['rpm_limit', 'tpm_limit', 'rpd_limit', 'is_enabled']))
        ->toBe(['rpm_limit' => 15, 'tpm_limit' => 250000, 'rpd_limit' => 1000, 'is_enabled' => true])
        ->and(AiProvider::query()->sole()->is_enabled)->toBeTrue()
        ->and(AiProvider::query()->sole()->credentials)->toBe(['api_key' => 'test-key-123'])
        ->and(DB::table('ai_providers')->value('credentials'))->not->toContain('test-key-123');
});

test('running it again keeps the saved key when none is entered', function () {
    AiProviderModel::factory()->for(AiProvider::factory()->state(['driver' => 'gemini', 'credentials' => ['api_key' => 'old-key']]), 'provider')
        ->create(['model_id' => config('ai.gemini.default_model')]);

    $this->artisan('app:setup-provider')
        ->expectsQuestion('Gemini API key (leave empty to keep the saved one)', '')
        ->expectsQuestion(RPM, '10')
        ->expectsQuestion(TPM, '1000')
        ->expectsQuestion(RPD, '20')
        ->expectsConfirmation(TEST_NOW, 'no')
        ->assertSuccessful();

    expect(AiProvider::query()->sole()->credentials)->toBe(['api_key' => 'old-key']);
});

test('a limit that is not a positive number saves nothing', function (string $limit) {
    $this->artisan('app:setup-provider')
        ->expectsQuestion('Gemini API key', 'test-key-123')
        ->expectsQuestion(RPM, $limit)
        ->assertFailed();

    expect(AiProvider::query()->sole()->credentials)->toBeNull()
        // What the seeder wrote stays as it was (D-075).
        ->and(AiProviderModel::query()->where('model_id', config('ai.gemini.default_model'))->sole()->rpm_limit)->toBe(15);
})->with(['0', '-1', 'many', '']);

test('the key is required the first time', function () {
    $this->artisan('app:setup-provider')->expectsQuestion('Gemini API key', '')->assertFailed();
});

test('the connection test reports a rejected key', function () {
    Http::fake(['*' => Http::response(['error' => ['code' => 403]], 403)]);

    $this->artisan('app:setup-provider')
        ->expectsQuestion('Gemini API key', 'bad-key')
        ->expectsQuestion(RPM, '15')
        ->expectsQuestion(TPM, '1000')
        ->expectsQuestion(RPD, '20')
        ->expectsConfirmation(TEST_NOW, 'yes')
        ->expectsOutputToContain('The test failed')
        ->assertFailed();

    Http::assertSentCount(1);
});
