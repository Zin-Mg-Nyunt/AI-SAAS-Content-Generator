<?php

namespace App\Dev\Mock;

/**
 * Props for the Settings preview (shape: SettingsPageProps in
 * resources/js/types/pages/settings.ts). Tabs use ?tab= in the preview only
 * (D-020). Design: User_Application_Page PDF 2, p6–p16. Preview-only.
 */
final class MockSettingsPage
{
    public const array STATES = ['default', 'email-pending', 'password-error', 'google-only', 'last-admin', 'two-factor-off'];

    public const array TABS = ['profile', 'email', 'password', 'appearance', 'two-factor', 'delete-account'];

    /**
     * @return array{props: array<string, mixed>, errors: array<string, string>, user: array<string, mixed>|null}
     */
    public static function page(string $state, string $tab, string $persona): array
    {
        $state = in_array($state, self::STATES, true) ? $state : 'default';
        $tab = in_array($tab, self::TABS, true) ? $tab : 'profile';

        // Two-Factor is an admin-only tab (HLD U6, G-22).
        if ($tab === 'two-factor' && $persona !== 'admin') {
            $tab = 'profile';
        }

        $user = MockPersonas::user($persona);
        $googleEmail = ($user['has_google'] ?? false) ? str_replace('@example.com', '@gmail.com', (string) $user['email']) : null;

        if ($state === 'google-only' && $user !== null) {
            $user = [...$user, 'name' => 'Htet Aung', 'email' => 'htet.gg@gmail.com', 'has_password' => false, 'has_google' => true];
            $googleEmail = 'htet.gg@gmail.com';
        }

        return [
            'props' => [
                'tab' => $tab,
                'googleEmail' => $googleEmail,
                'googleReauthenticated' => false,
                'pendingEmailChange' => $state === 'email-pending'
                    ? ['email' => 'thiri@shwecafe.com', 'expires_at' => '2026-11-26T11:30:00Z']
                    : null,
                'theme' => 'system',
                'twoFactor' => $persona === 'admin'
                    ? ['enabled' => $state !== 'two-factor-off', 'recoveryCodesLeft' => $state === 'two-factor-off' ? 0 : 6, 'recoveryCodesTotal' => 8]
                    : null,
                'account' => [
                    'credits' => MockPersonas::credits($persona)['available'] ?? 0,
                    'isLastActiveAdmin' => $persona === 'admin' && $state === 'last-admin',
                ],
            ],
            'errors' => $state === 'password-error'
                ? ['current_password' => 'The current password is incorrect.']
                : [],
            'user' => $state === 'google-only' ? $user : null,
        ];
    }
}
