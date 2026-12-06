<?php

use App\Domain\Billing\Models\CreditPackage;
use App\Domain\Catalog\Models\CustomTone;
use App\Domain\Catalog\Models\SystemTone;
use App\Domain\Catalog\Models\Template;
use App\Models\User;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Database\QueryException;

test('instructions sent to the model are not serialised', function () {
    expect(Template::factory()->create()->toArray())->not->toHaveKey('system_prompt')
        ->and(SystemTone::factory()->create()->toArray())->not->toHaveKey('style_instructions');
});

test('a category with templates cannot be deleted', function () {
    $template = Template::factory()->create();

    expect(fn () => $template->category()->firstOrFail()->delete())->toThrow(QueryException::class);
});

test('the longest allowed Burmese system prompt fits', function () {
    $prompt = str_repeat('မ', 20000);

    expect(Template::factory()->create(['system_prompt' => $prompt])->fresh()->system_prompt)->toBe($prompt);
});

test('custom tones belong to their user and go with them', function () {
    $user = User::factory()->create();
    $tone = $user->customTones()->create(['name' => 'Mine', 'sample_content' => 'Sample']);

    expect($tone->user_id)->toBe($user->id)
        ->and((new CustomTone(['user_id' => 99]))->user_id)->toBeNull();

    $user->delete();

    expect(CustomTone::query()->count())->toBe(0);
});

test('a deleted credit package is kept for history', function () {
    $package = CreditPackage::factory()->create();
    $package->delete();

    expect(CreditPackage::query()->count())->toBe(0)
        ->and(CreditPackage::withTrashed()->count())->toBe(1)
        ->and($package->currency)->toBe('usd');
});

test('lazy loading is refused outside production', function () {
    Template::factory()->count(2)->create();

    expect(fn () => Template::query()->get()->first()->category)->toThrow(LazyLoadingViolationException::class);
});
