<?php

namespace App\Domain\Generation;

use App\Domain\Generation\Enums\ToneType;
use App\Domain\Generation\Models\Generation;
use App\Domain\Providers\Data\GenerationPrompt;

/**
 * Builds the one prompt of a generation from its snapshot, so later edits to the template or tone
 * never change a request (HLD C4.3, B2.1 step 5). System text, in this order: the platform
 * instruction, the template's system prompt, the output length (D-071), the tone, the output language. The user's topic is
 * the user message. Wording lives in `config/generation.php` (D-047).
 */
class PromptBuilder
{
    public function build(Generation $generation): GenerationPrompt
    {
        $snapshot = $generation->snapshot;
        $prompts = (array) config('generation.prompt');

        $sections = [
            trim((string) $prompts['platform_instruction']),
            "## Template instructions\n".trim((string) $snapshot['template']['system_prompt']),
            $this->lengthSection((array) ($snapshot['output_length'] ?? []), $generation->language, $prompts),
            $this->toneSection((array) $snapshot['tone'], $prompts),
            trim((string) ($prompts['languages'][$generation->language] ?? '')),
        ];

        return new GenerationPrompt(
            systemText: implode("\n\n", array_filter($sections, fn (string $section) => $section !== '')),
            userText: (string) $generation->getAttribute('prompt'),
            language: $generation->language,
        );
    }

    /**
     * Generations started before D-071 have no length in their snapshot.
     *
     * @param  array<string, mixed>  $length
     * @param  array<string, mixed>  $prompts
     */
    private function lengthSection(array $length, string $language, array $prompts): string
    {
        if (! isset($length['value'], $length['amount'])) {
            return '';
        }

        return implode("\n", array_filter([
            '## Output length: '.ucfirst((string) $length['value']),
            "Target: {$length['amount']}.",
            trim((string) $prompts['output_length']),
            $language === 'my' ? trim((string) $prompts['output_length_burmese']) : '',
        ]));
    }

    /**
     * @param  array<string, mixed>  $tone
     * @param  array<string, mixed>  $prompts
     */
    private function toneSection(array $tone, array $prompts): string
    {
        $sample = trim((string) ($tone['sample_content'] ?? ''));

        if (($tone['type'] ?? null) === ToneType::Custom->value) {
            $description = trim((string) ($tone['description'] ?? ''));

            return implode("\n", array_filter([
                '## Tone',
                trim((string) $prompts['custom_tone']),
                $description !== '' ? "The user describes this style as: {$description}" : '',
                "<style_sample>\n{$sample}\n</style_sample>",
            ]));
        }

        $section = "## Tone: {$tone['name']}\n".trim((string) $tone['style_instructions']);

        if ($sample !== '') {
            $section .= "\n\n".trim((string) $prompts['system_tone_example'])."\n<tone_example>\n{$sample}\n</tone_example>";
        }

        return $section;
    }
}
