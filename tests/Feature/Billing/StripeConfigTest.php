<?php

use App\Domain\Billing\StripeConfig;

function stripeSettings(array $values): void
{
    config(['services.stripe' => [...['mode' => 'test', 'key' => null, 'secret' => null, 'webhook_secret' => null], ...$values]]);
}

test('no keys is allowed, and purchases are then unavailable', function () {
    stripeSettings([]);
    StripeConfig::assertValid();

    expect(StripeConfig::isConfigured())->toBeFalse()->and(StripeConfig::livemode())->toBeFalse();
});

test('keys of the selected mode are accepted', function (string $mode, string $secret) {
    stripeSettings(['mode' => $mode, 'key' => "pk_{$mode}_abc", 'secret' => $secret, 'webhook_secret' => 'whsec_abc']);
    StripeConfig::assertValid();

    expect(StripeConfig::isConfigured())->toBeTrue()->and(StripeConfig::livemode())->toBe($mode === 'live');
})->with([['test', 'sk_test_abc'], ['test', 'rk_test_abc'], ['live', 'sk_live_abc']]);

test('a wrong mode or a key of the other mode is refused without showing the key', function (array $values) {
    stripeSettings($values);

    expect(fn () => StripeConfig::assertValid())->toThrow(fn (RuntimeException $e) => expect($e->getMessage())->not->toContain('SECRETVALUE'));
})->with([
    'unknown mode' => [['mode' => 'sandbox']],
    'live secret in test' => [['secret' => 'sk_live_SECRETVALUE']],
    'test key in live' => [['mode' => 'live', 'key' => 'pk_test_SECRETVALUE']],
    'a secret as the public key' => [['key' => 'sk_test_SECRETVALUE']],
]);
