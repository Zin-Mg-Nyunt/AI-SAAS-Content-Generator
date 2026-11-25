<?php

use App\Dev\PreviewGate;

it('opens the preview only for the local environment with the flag enabled', function (string $environment, bool $flag, bool $expected) {
    expect(PreviewGate::allows($environment, $flag))->toBe($expected);
})->with([
    'local with flag' => ['local', true, true],
    'local without flag' => ['local', false, false],
    'production with flag' => ['production', true, false],
    'production without flag' => ['production', false, false],
    'staging with flag' => ['staging', true, false],
    'testing with flag' => ['testing', true, false],
]);
