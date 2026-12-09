<?php

namespace App\Domain\Providers;

use App\Domain\Providers\Contracts\AiProviderDriver;
use App\Domain\Providers\Exceptions\ProviderNotConfigured;

/** Driver name => driver, from `config('ai.drivers')` (HLD C4.2). */
class ProviderRegistry
{
    public function driver(string $name): AiProviderDriver
    {
        $class = config('ai.drivers')[$name] ?? null;

        if (! is_string($class) || ! is_subclass_of($class, AiProviderDriver::class)) {
            throw ProviderNotConfigured::unknownDriver($name);
        }

        return app($class);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys((array) config('ai.drivers'));
    }
}
