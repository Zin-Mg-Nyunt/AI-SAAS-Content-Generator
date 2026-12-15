<?php

namespace App\Domain\Providers\Exceptions;

use RuntimeException;

/** An admin change to a provider or model that isn't allowed; the message is safe to show. */
class ProviderChangeRefused extends RuntimeException {}
