<?php

namespace App\Dev\Mock;

use App\Domain\Generation\GenerationEvents;

/**
 * Props for the Generate preview (shape: GeneratePageProps in
 * resources/js/types/pages/generate.ts). Server-side states only: the Output
 * Box owner (HLD C6.3) and the shared `generationTracking` prop; everything
 * after that comes from the preview transport (resources/js/dev/actions/
 * generation.ts). Design: User_Application_Page PDF 1, p6–p15. Preview-only.
 */
final class MockGenerate
{
    public const array STATES = ['default', 'queued', 'processing', 'streaming', 'connection-lost', 'completed', 'owner-failed'];

    /** Owner ids the preview transport knows how to resume. */
    private const array ACTIVE_OWNERS = [
        'queued' => ['01JDGEN0000000000000000098', 'queued'],
        'processing' => ['01JDGEN0000000000000000097', 'processing'],
        'streaming' => ['01JDGEN0000000000000000099', 'streaming'],
        'connection-lost' => ['01JDGEN0000000000000000096', 'streaming'],
    ];

    private const string CREATED_AT = '2026-11-28T09:00:00Z';

    /**
     * The user's newest generation for a state, or null.
     *
     * @return array{id: string, status: string, created_at: string, ended_at: string|null, replay_available: bool}|null
     */
    public static function owner(string $state): ?array
    {
        if (isset(self::ACTIVE_OWNERS[$state])) {
            [$id, $status] = self::ACTIVE_OWNERS[$state];

            return ['id' => $id, 'status' => $status, 'created_at' => self::CREATED_AT, 'ended_at' => null, 'replay_available' => true];
        }

        return match ($state) {
            'completed' => ['id' => '01JDGEN0000000000000000090', 'status' => 'completed', 'created_at' => self::CREATED_AT, 'ended_at' => '2026-11-28T09:00:40Z', 'replay_available' => false],
            'owner-failed' => ['id' => '01JDGEN0000000000000000091', 'status' => 'failed', 'created_at' => self::CREATED_AT, 'ended_at' => '2026-11-28T09:00:30Z', 'replay_available' => false],
            default => null,
        };
    }

    /**
     * Shared `generationTracking` (HLD C6.3): the active generation and the
     * outcomes not yet acknowledged (an unseen failure toasts once).
     *
     * @return array{active: array{id: string, status: string, created_at: string}|null, notices: list<array<string, mixed>>}
     */
    public static function tracking(string $state): array
    {
        $owner = self::owner($state);
        $active = $owner !== null && in_array($owner['status'], ['queued', 'processing', 'streaming'], true)
            ? ['id' => $owner['id'], 'status' => $owner['status'], 'created_at' => $owner['created_at']]
            : null;

        return [
            'active' => $active,
            'notices' => $state === 'owner-failed'
                ? [['id' => $owner['id'], 'status' => 'failed', 'ended_at' => $owner['ended_at'], 'content_id' => null, 'failure_message' => GenerationEvents::failureMessage('provider_busy')]]
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function props(string $state, ?string $templateSlug): array
    {
        $state = in_array($state, self::STATES, true) ? $state : 'default';
        $templates = MockCatalog::generateTemplates();
        $selected = null;

        foreach ($templates as $template) {
            if ($template['slug'] === $templateSlug) {
                $selected = $template['id'];
            }
        }

        $owner = self::owner($state);

        return [
            'categories' => array_map(
                fn (array $category): array => ['id' => $category['id'], 'name' => $category['name'], 'slug' => $category['slug']],
                MockCatalog::activeCategories(),
            ),
            'options' => [
                'templates' => $templates,
                'systemTones' => MockCatalog::systemTones(),
                'customTones' => array_map(
                    fn (array $tone): array => ['id' => $tone['id'], 'name' => $tone['name']],
                    MockCatalog::customTones(),
                ),
                'models' => MockProviders::userChoices(),
                'generationCost' => 1,
                'promptMaxLength' => 2000,
            ],
            'selectedTemplateId' => $selected,
            'outputOwner' => $owner,
            // Completed owner: shown from Content History at once (no typing).
            'ownerContent' => $state === 'completed' ? MockContent::find(MockContent::items()[0]['id']) : null,
        ];
    }
}
