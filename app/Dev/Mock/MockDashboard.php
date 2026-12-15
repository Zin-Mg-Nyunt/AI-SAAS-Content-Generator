<?php

namespace App\Dev\Mock;

/**
 * Props for the user dashboard preview (shape: DashboardPageProps in
 * resources/js/types/pages/dashboard.ts). Each state is one design variant
 * (User_Application_Page PDF 1, p1–p5). Preview-only.
 */
final class MockDashboard
{
    public const array STATES = ['default', 'unverified', 'bonus-unavailable', 'generation-running', 'empty'];

    /**
     * @return array{props: array<string, mixed>, tracking: array<string, mixed>, persona: string|null, flash: array<string, mixed>}
     */
    public static function page(string $state): array
    {
        $state = in_array($state, self::STATES, true) ? $state : 'default';
        $hasHistory = in_array($state, ['default', 'generation-running'], true);

        $stats = match ($state) {
            'generation-running' => self::stats(available: 36, reserved: 1, total: 48, usedThisMonth: 19),
            'empty' => self::stats(available: 20, reserved: 0, total: 0, usedThisMonth: 0),
            'unverified', 'bonus-unavailable' => self::stats(available: 0, reserved: 0, total: 0, usedThisMonth: 0),
            default => self::stats(available: 37, reserved: 0, total: 48, usedThisMonth: 19),
        };

        return [
            'props' => [
                'stats' => $stats,
                'recentContent' => $hasHistory ? array_slice(MockContent::items(), 0, 5) : [],
                'quickGenerate' => [
                    'templates' => MockCatalog::generateTemplates(),
                    'systemTones' => MockCatalog::systemTones(),
                    'customTones' => array_map(
                        fn (array $tone): array => ['id' => $tone['id'], 'name' => $tone['name']],
                        MockCatalog::customTones(),
                    ),
                    'models' => MockProviders::userChoices(),
                    'generationCost' => 1,
                    'promptMaxLength' => 2000,
                ],
                // Quick Generate's Output Box owner (HLD C6.3), same ids as MockGenerate.
                'outputOwner' => $state === 'generation-running' ? MockGenerate::owner('streaming') : null,
                'ownerContent' => null,
            ],
            'tracking' => MockGenerate::tracking($state === 'generation-running' ? 'streaming' : 'default'),
            /** The unverified state needs an unverified signed-in user for the banner. */
            'persona' => $state === 'unverified' ? 'unverified' : null,
            'flash' => match ($state) {
                'empty' => [
                    'verification' => 'bonus-granted',
                    'toast' => ['type' => 'success', 'message' => 'Email verified. 20 credits added'],
                ],
                'bonus-unavailable' => [
                    'verification' => 'bonus-unavailable',
                    'toast' => ['type' => 'info', 'message' => "Email verified. The signup bonus isn't available for this email address."],
                ],
                default => [],
            },
        ];
    }

    /**
     * @return array{available_credits: int, reserved_credits: int, total_generations: int, credits_used_this_month: int, month_label: string}
     */
    private static function stats(int $available, int $reserved, int $total, int $usedThisMonth): array
    {
        return [
            'available_credits' => $available,
            'reserved_credits' => $reserved,
            'total_generations' => $total,
            'credits_used_this_month' => $usedThisMonth,
            'month_label' => 'November 2026',
        ];
    }
}
