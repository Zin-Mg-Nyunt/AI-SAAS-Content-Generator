<?php

namespace App\Domain\Generation\Enums;

/** Which table `generations.tone_id` points at (HLD C2: two tone tables, G-11). */
enum ToneType: string
{
    case System = 'system';
    case Custom = 'custom';
}
