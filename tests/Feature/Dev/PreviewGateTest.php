<?php

use Illuminate\Support\Facades\Process;

/*
 * Preview environment gate (D-012, D-015): bootstrap/app.php registers /dev/ui routes
 * only when APP_ENV=local AND PREVIEW_UI_ENABLED=true AND routes/dev.php exists. Each
 * case boots the real application in a separate process with the given environment.
 */
it('registers preview routes only for the local environment with the flag on', function (string $environment, string $flag, bool $expected) {
    $result = Process::path(base_path())
        ->env(['APP_ENV' => $environment, 'PREVIEW_UI_ENABLED' => $flag])
        ->run(['php', 'artisan', 'route:list', '--json']);

    expect($result->successful())->toBeTrue($result->errorOutput());

    $previewRoutes = collect(json_decode($result->output(), true))
        ->filter(fn (array $route) => str_starts_with($route['uri'], 'dev/ui'));

    expect($previewRoutes->isNotEmpty())->toBe($expected);
})->with([
    'local, flag on' => ['local', 'true', true],
    'local, flag off' => ['local', 'false', false],
    'production, flag on' => ['production', 'true', false],
    'production, flag off' => ['production', 'false', false],
]);
