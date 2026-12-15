<?php

namespace App\Domain\Providers\Exceptions;

use RuntimeException;

/** The provider accepted the request but sent nothing within the model's first-token timeout (HLD C4.4). */
class FirstTokenTimeout extends RuntimeException {}
