<?php

namespace App\Domain\Admin;

use App\Domain\Billing\StripeConfig;
use Illuminate\Support\Facades\Storage;

/**
 * The settings public pages receive (shape: PublicSiteSettings in resources/js/types/settings.ts).
 * Only what a visitor may see: no email sender, no generation cost, no provider data.
 */
class PublicSiteSettings
{
    public function __construct(private SettingsRepository $settings) {}

    /**
     * @return array{site_name: string, description: string, logo_url: string|null, favicon_url: string|null, support_email: string|null, social_links: array<string, string>, registration_enabled: bool, signup_bonus: int, maintenance: array{enabled: bool, message: string}, stripe_test_mode: bool}
     */
    public function toArray(): array
    {
        $general = $this->settings->group('general');
        $maintenance = $this->settings->group('maintenance');

        return [
            'site_name' => (string) $general['site_name'],
            'description' => (string) $general['description'],
            'logo_url' => $this->publicUrl($general['logo_path']),
            'favicon_url' => $this->publicUrl($general['favicon_path']),
            'support_email' => filled($general['support_email']) ? (string) $general['support_email'] : null,
            'social_links' => array_filter(
                array_map('strval', (array) $general['social_links']),
                fn (string $url): bool => $url !== '',
            ),
            'registration_enabled' => filter_var($this->settings->group('registration')['enabled'], FILTER_VALIDATE_BOOL),
            'signup_bonus' => (int) $this->settings->group('credits')['signup_bonus'],
            'maintenance' => [
                'enabled' => filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL),
                'message' => (string) $maintenance['message'],
            ],
            'stripe_test_mode' => ! StripeConfig::livemode(),
        ];
    }

    private function publicUrl(mixed $path): ?string
    {
        return is_string($path) && $path !== '' ? Storage::disk('public')->url($path) : null;
    }
}
