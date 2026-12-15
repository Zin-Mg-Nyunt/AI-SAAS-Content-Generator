<?php

namespace App\Domain\Billing;

use RuntimeException;

/**
 * The Stripe settings (HLD B3.2, C7.7). Mode, keys and webhook secret come from the environment
 * only; there is no mode switch in the app. Empty keys are allowed (checkout is then unavailable),
 * but a key of the other mode stops the app from booting, so test and live never mix.
 */
class StripeConfig
{
    private const array MODES = ['test', 'live'];

    public static function livemode(): bool
    {
        return config('services.stripe.mode') === 'live';
    }

    /** Whether purchases can be made: the keys and the webhook secret are all set. */
    public static function isConfigured(): bool
    {
        return filled(config('services.stripe.key'))
            && filled(config('services.stripe.secret'))
            && filled(config('services.stripe.webhook_secret'));
    }

    /**
     * @throws RuntimeException for an unknown mode or a key that does not belong to the mode
     */
    public static function assertValid(): void
    {
        $mode = config('services.stripe.mode');

        if (! in_array($mode, self::MODES, true)) {
            throw new RuntimeException('STRIPE_MODE must be "test" or "live".');
        }

        // A secret key may be a restricted one (rk_). The value is never put in the message.
        foreach (['key' => ['pk'], 'secret' => ['sk', 'rk']] as $name => $kinds) {
            $value = (string) config("services.stripe.{$name}");

            if ($value !== '' && ! preg_match('/^('.implode('|', $kinds).")_{$mode}_/", $value)) {
                throw new RuntimeException('STRIPE_'.strtoupper($name)." is not a {$mode} mode key, but STRIPE_MODE is \"{$mode}\".");
            }
        }
    }
}
