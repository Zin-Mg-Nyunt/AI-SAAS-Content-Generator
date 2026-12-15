<?php

use App\Dev\Mock\MockEmails;
use Illuminate\Support\Facades\Route;

/*
 * Email previews (/dev/ui/emails). Preview routes are never registered while testing (D-012),
 * so routes/dev.php is loaded explicitly.
 */
beforeEach(function () {
    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
});

it('lists every email', function () {
    $response = $this->get('/dev/ui/emails')->assertOk();

    foreach (array_keys(MockEmails::EMAILS) as $slug) {
        $response->assertSee("dev/ui/emails/{$slug}", false);
    }
});

it('renders each email with the mock branding and saves nothing', function (string $slug) {
    $this->get("/dev/ui/emails/{$slug}")
        ->assertOk()
        ->assertSee('Wordcraft')
        ->assertSee('support@wordcraft.example');

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('payments', 0);
})->with(array_keys(MockEmails::EMAILS));

it('answers 404 for an unknown email', function () {
    $this->get('/dev/ui/emails/unknown')->assertNotFound();
});
