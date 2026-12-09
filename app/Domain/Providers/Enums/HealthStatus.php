<?php

namespace App\Domain\Providers\Enums;

/** A model's health (HLD C4.4); the values match the `HealthStatus` type in resources/js/types/providers.ts. */
enum HealthStatus: string
{
    case Healthy = 'healthy';
    case Unhealthy = 'unhealthy';
    case CoolingDown = 'cooling_down';
    case Disabled = 'disabled';
}
