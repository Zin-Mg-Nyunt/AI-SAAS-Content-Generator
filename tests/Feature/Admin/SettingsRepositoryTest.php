<?php

use App\Domain\Admin\Models\Setting;
use App\Domain\Admin\SettingsRepository;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->settings = app(SettingsRepository::class));

test('defaults apply when nothing is stored', function () {
    expect($this->settings->group('credits'))->toBe(['signup_bonus' => 20, 'generation_cost' => 1])
        ->and($this->settings->group('registration'))->toBe(['enabled' => true])
        ->and($this->settings->group('maintenance')['enabled'])->toBeFalse()
        ->and(Setting::query()->count())->toBe(0);
});

test('an update keeps the other keys and is visible at once', function () {
    $this->settings->update('credits', ['signup_bonus' => 5]);
    $this->settings->update('credits', ['generation_cost' => 2]);

    expect($this->settings->group('credits'))->toBe(['signup_bonus' => 5, 'generation_cost' => 2]);
});

test('reading several groups queries the table once', function () {
    DB::enableQueryLog();

    $this->settings->group('credits');
    $this->settings->group('general');
    $this->settings->group('maintenance');

    expect(DB::getQueryLog())->toHaveCount(1);
});

test('unknown groups and keys are refused', function () {
    expect(fn () => $this->settings->group('smtp'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->settings->update('email', ['password' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(Setting::query()->count())->toBe(0);
});
