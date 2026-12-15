<?php

namespace App\Domain\Generation\Enums;

/** How long the user wants the output (D-071); the amounts live in config/output_lengths.php. */
enum OutputLength: string
{
    case Short = 'short';
    case Medium = 'medium';
    case Long = 'long';
}
