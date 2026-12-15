<?php

use App\Domain\Support\Enums\ContactMessageStatus;
use App\Domain\Support\Models\ContactMessage;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

function contactPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Visitor',
        'email' => 'Visitor@Example.com',
        'subject' => 'A question',
        'message' => 'How do credits work?',
        'website' => '',
        'started_at' => (int) (microtime(true) * 1000) - 10_000,
    ], $overrides);
}

beforeEach(fn () => RateLimiter::clear('contact'));

it('stores a guest message as New with a hashed IP and no raw address', function () {
    $this->from('/')->post('/contact', contactPayload(), ['REMOTE_ADDR' => '203.0.113.9'])
        ->assertRedirect('/')
        ->assertInertiaFlash('toast.type', 'success');

    $message = ContactMessage::sole();

    expect($message->status)->toBe(ContactMessageStatus::New)
        ->and($message->email)->toBe('visitor@example.com')
        ->and($message->ip_hash)->toBe(hash_hmac('sha256', '203.0.113.9', (string) config('app.key')))
        ->and(json_encode($message->getAttributes()))->not->toContain('203.0.113.9');
});

it('stores a signed-in user message the same way, without a user link', function () {
    $this->actingAs(User::factory()->create())->post('/contact', contactPayload())->assertRedirect();

    expect(ContactMessage::sole()->getAttributes())->not->toHaveKey('user_id');
});

it('shows validation errors under the fields and stores nothing', function () {
    $this->post('/contact', contactPayload([
        'name' => 'A',
        'email' => 'not-an-email',
        'subject' => 'Hi',
        'message' => 'short',
    ]))->assertSessionHasErrors(['name', 'email', 'subject', 'message']);

    expect(ContactMessage::count())->toBe(0);
});

it('enforces the maximum lengths', function () {
    $this->post('/contact', contactPayload([
        'name' => str_repeat('a', 101),
        'subject' => str_repeat('a', 151),
        'message' => str_repeat('a', 5001),
    ]))->assertSessionHasErrors(['name', 'subject', 'message']);
});

it('answers a filled honeypot as a success but stores nothing', function () {
    $this->post('/contact', contactPayload(['website' => 'https://spam.example']))
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success');

    expect(ContactMessage::count())->toBe(0);
});

it('answers a form sent faster than 3 seconds as a success but stores nothing', function (mixed $startedAt) {
    $this->post('/contact', contactPayload(['started_at' => $startedAt]))
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success');

    expect(ContactMessage::count())->toBe(0);
})->with([
    'one second ago' => fn () => (int) (microtime(true) * 1000) - 1_000,
    'missing' => null,
    'not a number' => 'soon',
]);

it('accepts a form filled in after more than 3 seconds', function () {
    $this->post('/contact', contactPayload(['started_at' => (int) (microtime(true) * 1000) - 4_000]));

    expect(ContactMessage::count())->toBe(1);
});

it('limits an IP to 3 messages in 10 minutes', function () {
    foreach (range(1, 3) as $ignored) {
        $this->post('/contact', contactPayload())->assertRedirect();
    }

    $this->post('/contact', contactPayload())->assertTooManyRequests();
    $this->post('/contact', contactPayload(), ['REMOTE_ADDR' => '198.51.100.7'])->assertRedirect();

    expect(ContactMessage::count())->toBe(4);
});

it('answers the landing page JSON request with JSON instead of a redirect', function () {
    $this->postJson('/contact', contactPayload())
        ->assertOk()
        ->assertExactJson(['message' => "Message sent. Thanks — we'll reply to your email."]);

    expect(ContactMessage::query()->count())->toBe(1);
});

it('answers invalid JSON requests with field errors', function () {
    $this->postJson('/contact', contactPayload(['email' => 'not-an-email']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});
