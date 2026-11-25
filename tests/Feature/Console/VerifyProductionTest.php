<?php

use Illuminate\Support\Facades\Artisan;

/*
 * app:verify-production (D-015). The passing case needs a real artifact with the
 * preview-only paths removed; the `production-artifact` CI job covers it. Here the
 * repository still contains those paths, so the command must fail and say why.
 */
function verifyProductionOutput(): array
{
    $exitCode = Artisan::call('app:verify-production');

    return [$exitCode, Artisan::output()];
}

function expectCheck(string $output, string $label, string $result): void
{
    expect($output)->toMatch('/'.preg_quote($label, '/').'.*?'.$result.'/');
}

beforeEach(function () {
    $this->app['env'] = 'production';
    config(['app.debug' => false, 'app.preview_ui_enabled' => false]);
});

it('passes the environment checks for a correct production configuration', function () {
    [, $output] = verifyProductionOutput();

    expectCheck($output, 'APP_ENV is production', 'PASS');
    expectCheck($output, 'APP_DEBUG is false', 'PASS');
    expectCheck($output, 'PREVIEW_UI_ENABLED is false', 'PASS');
    expectCheck($output, 'no dev/* routes registered', 'PASS');
    expectCheck($output, '/dev/ui does not match any route', 'PASS');
    expectCheck($output, 'Inertia DevTools are disabled', 'PASS');
});

it('fails and names the preview-only paths still present in the artifact', function () {
    [$exitCode, $output] = verifyProductionOutput();

    expect($exitCode)->toBe(1);
    expectCheck($output, 'no preview-only or test-only paths in the artifact (present: app/Dev, routes/dev.php', 'FAIL');
    expectCheck($output, 'App\\Dev classes are not loadable', 'FAIL');
});

it('fails when debug or the preview flag are switched on in production', function () {
    config(['app.debug' => true, 'app.preview_ui_enabled' => true]);

    [$exitCode, $output] = verifyProductionOutput();

    expect($exitCode)->toBe(1);
    expectCheck($output, 'APP_DEBUG is false', 'FAIL');
    expectCheck($output, 'PREVIEW_UI_ENABLED is false', 'FAIL');
});

it('fails outside the production environment', function () {
    $this->app['env'] = 'local';

    [$exitCode, $output] = verifyProductionOutput();

    expect($exitCode)->toBe(1);
    expectCheck($output, 'APP_ENV is production', 'FAIL');
});

it('never prints the application key', function () {
    [, $output] = verifyProductionOutput();

    expect($output)->not->toContain((string) config('app.key'));
});
