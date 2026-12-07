<?php

namespace App\Domain\Identity;

use App\Domain\Admin\SettingsRepository;

/**
 * Whether new accounts may be created: registration is switched on and maintenance
 * mode is off (HLD B1.1, G-20). Used by email registration and, later, Google sign-up.
 */
class RegistrationGate
{
    public function __construct(private SettingsRepository $settings) {}

    public function isOpen(): bool
    {
        return $this->settings->group('registration')['enabled'] === true
            && $this->settings->group('maintenance')['enabled'] !== true;
    }
}
