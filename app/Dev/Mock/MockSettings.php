<?php

namespace App\Dev\Mock;

/**
 * Mock site settings (shapes: resources/js/types/settings.ts). All launch content is a
 * placeholder (HLD G-34). The SMTP password is never included. Preview-only.
 */
final class MockSettings
{
    /**
     * @return array<string, mixed>
     */
    public static function general(): array
    {
        return [
            'site_name' => 'Wordcraft',
            'description' => 'Placeholder: template-based AI writing for creators, businesses and marketing teams, in English and Burmese.',
            'logo_url' => null,
            'favicon_url' => null,
            'support_email' => 'support@wordcraft.example',
            'social_links' => [
                'facebook' => 'https://facebook.com/wordcraft.example',
                'linkedin' => 'https://linkedin.com/company/wordcraft-example',
            ],
        ];
    }

    /**
     * What public pages receive (PublicSiteSettings).
     *
     * @return array<string, mixed>
     */
    public static function public(bool $maintenance = false): array
    {
        return [
            ...self::general(),
            'registration_enabled' => true,
            'signup_bonus' => 20,
            'maintenance' => self::maintenance($maintenance),
            'stripe_test_mode' => true,
        ];
    }

    /**
     * Admin → Settings, all tabs (AdminSettings).
     *
     * @return array<string, mixed>
     */
    public static function admin(bool $maintenance = false): array
    {
        return [
            'general' => self::general(),
            'registration' => ['enabled' => true],
            'credits' => ['signup_bonus' => 20, 'generation_cost' => 1],
            'email' => [
                'host' => 'smtp.example.com',
                'port' => 587,
                'username' => 'no-reply@wordcraft.example',
                'encryption' => 'tls',
                'from_address' => 'no-reply@wordcraft.example',
                'from_name' => 'Wordcraft',
                'password_set' => true,
            ],
            'maintenance' => self::maintenance($maintenance),
        ];
    }

    /**
     * @return array{enabled: bool, message: string}
     */
    private static function maintenance(bool $enabled): array
    {
        return [
            'enabled' => $enabled,
            'message' => 'Scheduled maintenance: generating, buying and editing are paused. You can still view and export your content.',
        ];
    }
}
