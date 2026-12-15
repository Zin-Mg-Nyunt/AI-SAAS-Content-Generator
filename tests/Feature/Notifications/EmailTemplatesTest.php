<?php

use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\Models\Payment;
use App\Models\User;
use App\Notifications\EmailChangedNotice;
use App\Notifications\PaymentReceipt;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyNewEmail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    app(SettingsRepository::class)->update('general', ['site_name' => 'Wordcraft', 'support_email' => 'help@wordcraft.test']);
    $this->user = User::factory()->create(['email' => 'owner@example.com']);
});

/** The rendered HTML of a mail message. */
function renderedMail(object $notification, object $notifiable): string
{
    return (string) $notification->toMail($notifiable)->render();
}

it('brands every email with the site name and support email from Settings, never the app name', function (Closure $make) {
    config(['app.name' => 'Internal App Name']);

    $html = renderedMail($make(), $this->user);

    expect($html)
        ->toContain('Wordcraft')
        ->toContain('The Wordcraft team')
        ->toContain('mailto:help@wordcraft.test')
        ->toContain('#4F46E5')
        ->not->toContain('Internal App Name')
        ->not->toContain('laravel.com');
})->with([
    'verify email' => fn () => new QueuedVerifyEmail,
    'reset password' => fn () => new ResetPasswordNotification('token-1'),
    'confirm new email' => fn () => new VerifyNewEmail('token-2'),
    'email changed' => fn () => new EmailChangedNotice('new@example.com'),
    'receipt' => fn () => new PaymentReceipt(Payment::factory()->paid()->create()),
]);

it('leaves the support line out when no support email is set', function () {
    app(SettingsRepository::class)->update('general', ['support_email' => null]);

    expect(renderedMail(new EmailChangedNotice('new@example.com'), $this->user))->not->toContain('Questions? Write to');
});

it('sends a reset email whose button opens the reset mode of /auth', function () {
    $message = (new ResetPasswordNotification('token-1'))->toMail($this->user);

    expect($message->subject)->toBe('Reset your password')
        ->and($message->actionUrl)->toBe(url('/auth?mode=reset&token=token-1&email=owner%40example.com'))
        ->and((string) $message->render())->toContain('expires in 60 minutes');
});

it('sends a verification email with a signed link that lasts 60 minutes', function () {
    $message = (new QueuedVerifyEmail)->toMail($this->user);

    expect($message->subject)->toBe('Verify your email address')
        ->and($message->actionUrl)->toContain('/email/verify/'.$this->user->id.'/')
        ->and($message->actionUrl)->toContain('signature=')
        ->and((string) $message->render())->toContain('The link works for 60 minutes');
});

it('shows the receipt as a table and marks test payments', function () {
    $payment = Payment::factory()->paid()->create(['credits' => 150, 'amount_cents' => 1299, 'livemode' => false]);

    $html = renderedMail(new PaymentReceipt($payment), $this->user);

    expect($html)
        ->toContain('<table')
        ->toContain('$12.99 USD')
        ->toContain('Payment number')
        ->toContain('This was a test payment');

    $payment->forceFill(['livemode' => true])->save();

    expect(renderedMail(new PaymentReceipt($payment), $this->user))->not->toContain('This was a test payment');
});

it('uses the branded reset email when a password reset is requested', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'owner@example.com']);

    Notification::assertSentTo($this->user, ResetPasswordNotification::class);
});
