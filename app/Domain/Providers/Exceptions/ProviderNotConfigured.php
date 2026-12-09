<?php

namespace App\Domain\Providers\Exceptions;

use RuntimeException;

/** A model or provider can't be called as configured. The message never contains a credential. */
class ProviderNotConfigured extends RuntimeException
{
    public static function missingKey(): self
    {
        return new self('The provider has no API key.');
    }

    public static function unknownDriver(string $driver): self
    {
        return new self("No driver is registered for [{$driver}].");
    }

    public static function missingModelSettings(string $modelId): self
    {
        return new self("config/ai.php has no output settings for model [{$modelId}].");
    }
}
