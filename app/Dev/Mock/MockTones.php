<?php

namespace App\Dev\Mock;

/**
 * Props for the My Tones preview (shape: TonesPageProps in
 * resources/js/types/pages/tones.ts). States follow the design
 * (User_Application_Page PDF 1, p22–p24). Preview-only.
 */
final class MockTones
{
    public const array STATES = ['default', 'empty', 'limit'];

    /**
     * @return array<string, mixed>
     */
    public static function props(string $state): array
    {
        $state = in_array($state, self::STATES, true) ? $state : 'default';

        return [
            'systemTones' => MockCatalog::systemTones(),
            'customTones' => match ($state) {
                'empty' => [],
                'limit' => self::fullList(),
                default => MockCatalog::customTones(),
            },
            'limits' => [
                'maxTones' => 20,
                'nameMax' => 60,
                'sampleMin' => 50,
                'sampleMax' => 3000,
                'descriptionMax' => 300,
            ],
        ];
    }

    /**
     * Twenty tones: the three handcrafted ones plus generated fillers.
     *
     * @return list<array<string, mixed>>
     */
    private static function fullList(): array
    {
        $tones = MockCatalog::customTones();
        $names = ['LinkedIn voice', 'Newsletter warm', 'Promo punchy', 'Support calm', 'Menu descriptions', 'Event invites', 'Recipe notes', 'Founder letters', 'Product launches', 'Holiday greetings', 'Staff updates', 'Review replies', 'Short captions', 'Long reads', 'FAQ answers', 'Partner emails', 'Story posts'];

        foreach ($names as $index => $name) {
            $tones[] = [
                'id' => 301 + $index,
                'name' => $name,
                'description' => $index % 3 === 0 ? null : "Our {$name} style for Shwe Café.",
                'sample_content' => "A sample written in our {$name} style. It keeps sentences short, friendly and clear, and ends with a simple call to action.",
                'updated_at' => sprintf('2026-10-%02dT09:00:00Z', 28 - $index),
            ];
        }

        return $tones;
    }
}
