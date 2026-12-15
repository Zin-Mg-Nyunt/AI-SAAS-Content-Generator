<?php

use App\Domain\Billing\Models\Payment;
use App\Notifications\PaymentReceipt;

test('the receipt shows what was bought', function () {
    $payment = Payment::factory()->paid()->create(['credits' => 120, 'amount_cents' => 999, 'package_snapshot' => ['name' => 'Pro pack', 'credits' => 120, 'price_cents' => 999, 'currency' => 'usd']]);
    $payment->forceFill(['paid_at' => '2026-12-11 09:30:00']);

    $mail = (new PaymentReceipt($payment))->toMail($payment->user);

    expect($mail->subject)->toBe('Your receipt: 120 credits')
        ->and((string) $mail->render())->toContain('Pro pack', '$9.99 USD', '11 Dec 2026, 09:30 UTC', '120 credits', 'No real money was charged');
});

test('a live receipt has no test note', function () {
    $payment = Payment::factory()->paid()->create(['livemode' => true]);

    expect((string) (new PaymentReceipt($payment))->toMail($payment->user)->render())->not->toContain('test payment');
});
