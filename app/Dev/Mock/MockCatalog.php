<?php

namespace App\Dev\Mock;

use App\Domain\Generation\OutputLengths;

/**
 * Mock catalog: categories, templates, system tones and custom tones
 * (shapes: resources/js/types/catalog.ts). Preview-only.
 */
final class MockCatalog
{
    /**
     * Admin view of all categories, including an inactive one (TemplateCategory[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function categories(): array
    {
        $categories = [
            [1, 'Social Media', 'social-media', true],
            [2, 'Blog', 'blog', true],
            [3, 'E-commerce', 'e-commerce', true],
            [4, 'Email', 'email', true],
            [5, 'Ads', 'ads', true],
            [6, 'Business', 'business', true],
            [7, 'Seasonal', 'seasonal', false],
        ];

        return array_map(fn (array $row): array => [
            'id' => $row[0],
            'name' => $row[1],
            'slug' => $row[2],
            'is_active' => $row[3],
            'sort_order' => $row[0],
            'templates_count' => count(array_filter(
                self::adminTemplates(),
                fn (array $template): bool => $template['category_id'] === $row[0],
            )),
        ], $categories);
    }

    /**
     * Active categories that have at least one active template (landing, generate pages).
     *
     * @return list<array<string, mixed>>
     */
    public static function activeCategories(): array
    {
        $categoriesWithActiveTemplates = array_unique(array_column(self::templates(), 'category_id'));

        return array_values(array_filter(
            self::categories(),
            fn (array $category): bool => $category['is_active']
                && in_array($category['id'], $categoriesWithActiveTemplates, true),
        ));
    }

    /**
     * Templates for the generate forms: with the output lengths each one offers (D-071).
     *
     * @return list<array<string, mixed>>
     */
    public static function generateTemplates(): array
    {
        $slugs = array_column(self::categories(), 'slug', 'id');

        return array_map(fn (array $template): array => [
            ...$template,
            'lengths' => OutputLengths::options($template['slug'], $slugs[$template['category_id']]),
        ], self::templates());
    }

    /**
     * Templates as users see them: active only, no system prompt (TemplateSummary[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function templates(): array
    {
        $active = array_filter(self::adminTemplates(), fn (array $template): bool => $template['is_active']);

        return array_values(array_map(fn (array $template): array => [
            'id' => $template['id'],
            'slug' => $template['slug'],
            'name' => $template['name'],
            'description' => $template['description'],
            'icon' => $template['icon'],
            'category_id' => $template['category_id'],
            'category_name' => $template['category_name'],
        ], $active));
    }

    /**
     * Admin view of all templates, including system prompts (AdminTemplate[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function adminTemplates(): array
    {
        $categoryNames = [1 => 'Social Media', 2 => 'Blog', 3 => 'E-commerce', 4 => 'Email', 5 => 'Ads', 6 => 'Business', 7 => 'Seasonal'];

        /**
         * [id, category_id, name, icon, description, active, sort_order]. The first 12 by
         * sort order are the cards shown before "Show all templates" (landing design).
         */
        $templates = [
            [1, 1, 'Facebook Post', 'MessageSquare', 'An engaging post with a hook, body and call to action, sized for the feed.', true, 1],
            [2, 1, 'Instagram Caption', 'Image', 'A caption with line breaks and relevant hashtags.', true, 2],
            [3, 1, 'TikTok Video Script', 'Video', 'A video script with a strong opening hook and scene cues.', true, 3],
            [4, 1, 'LinkedIn Post', 'Briefcase', 'A professional post that shares an insight and invites discussion.', true, 4],
            [5, 1, 'Hashtag Generator', 'Hash', 'A focused set of hashtags grouped by reach and relevance.', true, 13],
            [6, 2, 'Blog Article Writer', 'Newspaper', 'A structured, SEO-friendly article with headings and a clear takeaway.', true, 5],
            [7, 2, 'Blog Outline', 'ListTree', 'A section-by-section outline you can expand into a full article.', true, 6],
            [8, 2, 'SEO Meta Description', 'Search', 'A meta description that earns the click.', true, 14],
            [9, 3, 'Product Description', 'ShoppingBag', 'Benefit-led copy for a product page, with key features and specs.', true, 7],
            [10, 3, 'Product Title Ideas', 'Tag', 'Clear, searchable product title options.', true, 8],
            [11, 4, 'Promotional Email', 'Mail', 'Subject line, preview text and body for a sale or launch email.', true, 9],
            [12, 4, 'Newsletter Intro', 'Inbox', 'A warm opening paragraph for your weekly or monthly newsletter.', true, 10],
            [13, 4, 'Welcome Email', 'MailOpen', 'A warm onboarding email for new customers or subscribers.', true, 15],
            [14, 5, 'Facebook Ad Copy', 'Target', 'Primary text, headline and description for a Meta ad.', true, 11],
            [15, 5, 'Google Ads Headlines', 'Megaphone', 'Headlines within Google Ads character limits.', true, 12],
            [16, 6, 'Business Proposal Intro', 'Presentation', 'A persuasive opening section for a business proposal.', true, 16],
            [17, 6, 'Company Announcement', 'Building2', 'A clear internal or public announcement with key details.', true, 17],
            [18, 6, 'Press Release', 'FileText', 'A news-style release with headline, dateline and boilerplate.', true, 18],
            [19, 6, 'Job Description', 'UserRoundSearch', 'A role description with responsibilities and requirements.', false, 19],
            [20, 7, 'Thingyan Greeting', 'PartyPopper', 'A festive Thingyan greeting for customers and partners.', false, 20],
        ];

        usort($templates, fn (array $a, array $b): int => $a[6] <=> $b[6]);

        return array_map(fn (array $row): array => [
            'id' => $row[0],
            'slug' => str($row[2])->slug()->toString(),
            'name' => $row[2],
            'description' => $row[4],
            'icon' => $row[3],
            'category_id' => $row[1],
            'category_name' => $categoryNames[$row[1]],
            'system_prompt' => "You are an expert copywriter. Write one {$row[2]} for the user's topic. "
                .'Follow the requested tone and language. Use clear Markdown structure. '
                .'Do not add a preamble or explain what you are doing.',
            'is_active' => $row[5],
            'sort_order' => $row[6],
            'updated_at' => sprintf('2026-11-%02dT09:%02d:00Z', 1 + ($row[0] % 20), $row[0] * 3 % 60),
        ], $templates);
    }

    /**
     * System tones as users see them: active only (SystemToneSummary[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function systemTones(): array
    {
        $active = array_filter(self::adminSystemTones(), fn (array $tone): bool => $tone['is_active']);

        return array_values(array_map(fn (array $tone): array => [
            'id' => $tone['id'],
            'name' => $tone['name'],
            'description' => $tone['description'],
        ], $active));
    }

    /**
     * Admin view of all system tones (AdminSystemTone[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function adminSystemTones(): array
    {
        return [
            [
                'id' => 1,
                'name' => 'Professional',
                'description' => 'Clear, confident and polished. Good for business updates.',
                'style_instructions' => 'Write in a confident, precise and polished voice. Avoid slang and exclamation marks.',
                'sample_content' => 'We are pleased to share our third-quarter results with our partners.',
                'is_active' => true,
                'sort_order' => 1,
                'updated_at' => '2026-11-10T08:00:00Z',
            ],
            [
                'id' => 2,
                'name' => 'Friendly Expert',
                'description' => 'Knowledgeable but warm; explains without jargon.',
                'style_instructions' => 'Sound like a helpful expert talking to a friend. Explain terms simply and stay encouraging.',
                'sample_content' => 'Think of a component like a LEGO brick: small, reusable, and easy to snap together.',
                'is_active' => true,
                'sort_order' => 2,
                'updated_at' => '2026-11-10T08:05:00Z',
            ],
            [
                'id' => 3,
                'name' => 'Casual',
                'description' => 'Relaxed and conversational, like talking to a friend.',
                'style_instructions' => 'Use short sentences, everyday words and a relaxed rhythm.',
                'sample_content' => null,
                'is_active' => true,
                'sort_order' => 3,
                'updated_at' => '2026-11-04T10:00:00Z',
            ],
            [
                'id' => 4,
                'name' => 'Persuasive',
                'description' => 'Benefit-led with a clear call to action.',
                'style_instructions' => 'Lead with the reader\'s benefit, back it with one proof point, and end with a direct call to action.',
                'sample_content' => 'Stop losing hours to blank pages. Start writing in seconds today.',
                'is_active' => true,
                'sort_order' => 4,
                'updated_at' => '2026-11-04T10:10:00Z',
            ],
            [
                'id' => 5,
                'name' => 'Witty',
                'description' => 'Light humour and wordplay, still on message.',
                'style_instructions' => 'Add light wordplay or a playful twist, but keep the key message clear.',
                'sample_content' => null,
                'is_active' => true,
                'sort_order' => 5,
                'updated_at' => '2026-11-01T12:00:00Z',
            ],
            [
                'id' => 6,
                'name' => 'Festive',
                'description' => 'Celebratory, for Thingyan and holiday campaigns.',
                'style_instructions' => 'Sound joyful and celebratory. Mention the occasion and wish the reader well.',
                'sample_content' => null,
                'is_active' => false,
                'sort_order' => 7,
                'updated_at' => '2026-10-28T09:00:00Z',
            ],
        ];
    }

    /**
     * The signed-in user's own tones (CustomTone[]); max 20 per user.
     *
     * @return list<array<string, mixed>>
     */
    public static function customTones(): array
    {
        return [
            [
                'id' => 201,
                'name' => 'Shwe Café voice',
                'description' => 'Warm, local and a little playful, for our café posts.',
                'sample_content' => 'Rainy afternoon in Yangon? Our cold brew is smooth, never bitter, and ready by noon. Pop in, grab a window seat, and slow down with us.',
                'updated_at' => '2026-11-18T07:30:00Z',
            ],
            [
                'id' => 202,
                'name' => 'Formal Burmese',
                'description' => 'Respectful tone for official customer notices.',
                'sample_content' => 'လူကြီးမင်းတို့အား အသိပေးအပ်ပါသည်။ ဆိုင်ခွဲအသစ်ကို ဒီဇင်ဘာလ ၁ ရက်နေ့တွင် ဖွင့်လှစ်မည်ဖြစ်ပါသည်။ ကျေးဇူးတင်ပါသည်။',
                'updated_at' => '2026-11-12T03:15:00Z',
            ],
            [
                'id' => 203,
                'name' => 'Gen Z hype',
                'description' => null,
                'sample_content' => 'ok but this cold brew is literally unmatched. smooth, zero bitterness, and it hits different on a 35° day. no notes.',
                'updated_at' => '2026-11-05T15:45:00Z',
            ],
        ];
    }
}
