<?php

namespace App\Dev\Mock;

/**
 * Props for the auth page preview (shape: AuthPageProps in
 * resources/js/types/pages/auth.ts). Each state is one design variant
 * (Authentication_Page PDF). Field errors are passed as the `errors` prop, the way
 * Laravel/Inertia deliver validation errors. Preview-only.
 */
final class MockAuth
{
    /** state => mode */
    public const array STATES = [
        'login' => 'login',
        'login-invalid' => 'login',
        'login-throttled' => 'login',
        'login-suspended' => 'login',
        'password-updated' => 'login',
        'register' => 'register',
        'register-errors' => 'register',
        'registration-closed' => 'register',
        'google-link' => 'google-link',
        'forgot' => 'forgot',
        'reset' => 'reset',
        'reset-expired' => 'reset',
        'verification-expired' => 'verification-expired',
        'two-factor-setup' => 'two-factor-setup',
        'two-factor' => 'two-factor',
    ];

    /** Modes a visitor can open directly with ?mode= (no state given). */
    public const array MODES = ['login', 'register', 'forgot', 'reset', 'verification-expired', 'google-link', 'two-factor-setup', 'two-factor'];

    /**
     * @return array{props: array<string, mixed>, errors: array<string, string>, toast: array{type: string, message: string}|null}
     */
    public static function page(?string $state, ?string $mode, bool $maintenance, ?string $intended): array
    {
        if ($state === null || ! array_key_exists($state, self::STATES)) {
            $state = in_array($mode, self::MODES, true) ? $mode : 'login';
        }

        $mode = self::STATES[$state];
        $settings = MockSettings::public($maintenance);

        return [
            'props' => [
                'mode' => $mode,
                'settings' => [
                    'site_name' => $settings['site_name'],
                    'registration_enabled' => $state !== 'registration-closed',
                    'maintenance' => $settings['maintenance'],
                    'signup_bonus' => $settings['signup_bonus'],
                    'support_email' => $settings['support_email'],
                ],
                'email' => in_array($state, ['reset', 'google-link', 'verification-expired'], true) ? 'thiri.aung@example.com' : null,
                'resetToken' => $state === 'reset' ? 'preview-reset-token' : null,
                'resetLinkExpired' => $state === 'reset-expired',
                'intended' => $intended,
                'notice' => $state === 'login-suspended'
                    ? ['kind' => 'suspended', 'title' => 'Account suspended until 30 Nov 2026']
                    : null,
                'twoFactor' => $mode === 'two-factor-setup'
                    ? ['qrSvg' => self::fakeQrSvg(), 'secret' => 'JBSW Y3DP EHPK 3PXP']
                    : null,
            ],
            'errors' => match ($state) {
                'login-invalid' => ['email' => "These credentials don't match our records."],
                'login-throttled' => ['email' => 'Too many login attempts. Please try again in 52 seconds.'],
                'register-errors' => [
                    'email' => 'This email is already registered.',
                    'password' => 'This password has appeared in a data breach. Choose another.',
                    'password_confirmation' => "Passwords don't match.",
                ],
                default => [],
            },
            'toast' => $state === 'password-updated'
                ? ['type' => 'success', 'message' => 'Password updated. Log in with your new password. Your email is now verified.']
                : null,
        ];
    }

    /**
     * A decorative QR-like grid (not scannable). The real QR code is Fortify's SVG in Stage C.
     */
    private static function fakeQrSvg(): string
    {
        $cells = '';

        for ($y = 0; $y < 21; $y++) {
            for ($x = 0; $x < 21; $x++) {
                $finder = ($x < 7 && $y < 7) || ($x > 13 && $y < 7) || ($x < 7 && $y > 13);
                $on = $finder
                    ? ($x % 6 === 0 || $y % 6 === 0 || ($x % 7 > 1 && $x % 7 < 5 && $y % 7 > 1 && $y % 7 < 5) || ($x > 13 && ($x - 14) % 6 === 0))
                    : (($x * 7 + $y * 13 + $x * $y) % 3 === 0);

                if ($on) {
                    $cells .= sprintf('<rect x="%d" y="%d" width="1" height="1"/>', $x, $y);
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 21 21" shape-rendering="crispEdges" fill="currentColor">'.$cells.'</svg>';
    }
}
