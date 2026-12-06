<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\SystemTone;
use Illuminate\Database\Seeder;

/** Starting system tones. Runs only while there is none, so admin edits are never undone. */
class SystemToneSeeder extends Seeder
{
    public function run(): void
    {
        if (SystemTone::query()->exists()) {
            return;
        }

        $tones = [
            [
                'name' => 'Professional',
                'description' => 'Clear, confident and polished. Good for business updates.',
                'style_instructions' => 'Write in a confident, precise and polished voice. Avoid slang and exclamation marks.',
            ],
            [
                'name' => 'Friendly Expert',
                'description' => 'Knowledgeable but warm; explains without jargon.',
                'style_instructions' => 'Sound like a helpful expert talking to a friend. Explain terms simply and stay encouraging.',
            ],
            [
                'name' => 'Casual',
                'description' => 'Relaxed and conversational, like talking to a friend.',
                'style_instructions' => 'Use short sentences, everyday words and a relaxed rhythm.',
            ],
            [
                'name' => 'Persuasive',
                'description' => 'Benefit-led with a clear call to action.',
                'style_instructions' => 'Lead with the benefit to the reader, support it with one concrete point, and end with a direct call to action. Do not invent proof or urgency.',
            ],
            [
                'name' => 'Witty',
                'description' => 'Light humour and wordplay, still on message.',
                'style_instructions' => 'Add light wordplay or a playful twist, but keep the key message clear. Avoid sarcasm and jokes at anyone’s expense.',
            ],
        ];

        foreach ($tones as $position => $tone) {
            SystemTone::query()->create([...$tone, 'sort_order' => $position + 1]);
        }
    }
}
