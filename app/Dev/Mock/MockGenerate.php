<?php

namespace App\Dev\Mock;

/**
 * Props for the Generate preview (shape: GeneratePageProps in
 * resources/js/types/pages/generate.ts). Server-side states only; the
 * client-side outcomes (streaming, cut off, failed) come from the preview
 * transport in A5.3. Design: User_Application_Page PDF 1, p6–p15. Preview-only.
 */
final class MockGenerate
{
    public const array STATES = ['default', 'queued', 'streaming', 'completed', 'did-not-complete'];

    /**
     * @return array<string, mixed>
     */
    public static function props(string $state, ?string $templateSlug): array
    {
        $state = in_array($state, self::STATES, true) ? $state : 'default';
        $templates = MockCatalog::templates();
        $selected = null;

        foreach ($templates as $template) {
            if ($template['slug'] === $templateSlug) {
                $selected = $template['id'];
            }
        }

        $lastCompleted = $state === 'completed' ? MockContent::find(MockContent::items()[0]['id']) : null;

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
                'generationCost' => 1,
                'promptMaxLength' => 2000,
            ],
            'selectedTemplateId' => $selected,
            'activeGeneration' => match ($state) {
                'queued' => ['id' => '01JDGEN0000000000000000098', 'status' => 'queued'],
                'streaming' => ['id' => '01JDGEN0000000000000000099', 'status' => 'streaming'],
                default => null,
            },
            'lastCompleted' => $lastCompleted,
            'lastDidNotComplete' => $state === 'did-not-complete',
        ];
    }
}
