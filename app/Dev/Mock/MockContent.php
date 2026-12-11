<?php

namespace App\Dev\Mock;

/**
 * Mock content history for the "user" persona (shapes: ContentSummary / ContentDetail
 * in resources/js/types/generation.ts). Newest first. Preview-only.
 */
final class MockContent
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function items(): array
    {
        $handcrafted = [
            ['Cold brew launch post for Shwe Café', 'Facebook Post', 'MessageSquare', 'Social Media', 'Shwe Café voice', 'custom', 'en', 'Your new afternoon ritual. Our slow-steeped cold brew lands at Shwe Café this Friday — smooth, bold and never bitter.', '2026-11-24T09:14:00Z'],
            ['What is a React component?', 'Blog Article Writer', 'Newspaper', 'Blog', 'Friendly Expert', 'system', 'en', 'A component is a small, reusable piece of UI. A button, a product card, or an entire page can each be a component.', '2026-11-22T09:14:00Z'],
            ['Weekend brunch special: mohinga bowl + iced coffee', 'Instagram Caption', 'Image', 'Social Media', 'Casual', 'system', 'en', 'Weekend plans: sorted. Mohinga bowl + iced coffee for 9,500 Ks, all Saturday and Sunday.', '2026-11-21T04:30:00Z'],
            ['ဆိုင်ခွဲအသစ် ဖွင့်လှစ်ခြင်း အသိပေးချက်', 'Company Announcement', 'Building2', 'Business', 'Formal Burmese', 'custom', 'my', 'လူကြီးမင်းတို့အား ဝမ်းမြောက်စွာ အသိပေးအပ်ပါသည်။ Shwe Café ဆိုင်ခွဲအသစ်ကို ဒီဇင်ဘာလ ၁ ရက်နေ့တွင် ဖွင့်လှစ်မည်ဖြစ်ပါသည်။', '2026-11-20T06:00:00Z'],
            ['11.11 sale on all coffee beans', 'Promotional Email', 'Mail', 'Email', 'Persuasive', 'system', 'en', '1. Cold Brew Delivered in Yangon 2. Smooth, Never Bitter 3. Order by 10am, Sip by Noon…', '2026-11-10T02:00:00Z'],
            ['Arabica single-origin beans from Pyin Oo Lwin', 'Product Description', 'ShoppingBag', 'E-commerce', 'Professional', 'system', 'en', 'Grown at 1,100 metres in the hills of Pyin Oo Lwin, these beans bring notes of dark chocolate and red fruit.', '2026-11-08T10:20:00Z'],
            ['ကော်ဖီစေ့ အသစ်ရောက် ကြော်ငြာ', 'Facebook Ad Copy', 'Target', 'Ads', 'Persuasive', 'system', 'my', 'ပြင်ဦးလွင်မှ ကော်ဖီစေ့အသစ်များ ရောက်ရှိပါပြီ။ ယနေ့ပဲ မှာယူလိုက်ပါ။', '2026-11-06T08:45:00Z'],
            ['Welcome email for new loyalty members', 'Welcome Email', 'MailOpen', 'Email', 'Friendly Expert', 'system', 'en', "Welcome to the Shwe Café family! Here's how your loyalty card works and your first free drink.", '2026-11-03T11:00:00Z'],
            ['Hiring: barista for our Bahan branch', 'Job Description', 'UserRoundSearch', 'Business', 'Professional', 'system', 'en', 'We are looking for a friendly, detail-oriented barista to join our Bahan team.', '2026-10-30T07:10:00Z'],
            ['Thingyan opening hours', 'Facebook Post', 'MessageSquare', 'Social Media', 'Festive', 'system', 'en', 'Happy Thingyan! Our opening hours change from 13–17 April. Stay cool and celebrate safely.', '2026-10-25T05:00:00Z'],
            ['Google ads for cold brew delivery', 'Google Ads Headlines', 'Megaphone', 'Ads', 'Gen Z hype', 'custom', 'en', 'Cold Brew Delivered Fast | Smooth, Never Bitter | Order by 10am', '2026-10-20T09:00:00Z'],
            ['Blog outline: brewing pour-over at home', 'Blog Outline', 'ListTree', 'Blog', 'Friendly Expert', 'system', 'en', '1. Why pour-over 2. Gear you need 3. Grind size 4. Step-by-step brew 5. Troubleshooting', '2026-10-18T13:30:00Z'],
        ];

        /** Templates and tones that no longer exist show "(no longer available)". */
        $unavailableTemplates = ['Job Description'];
        $unavailableTones = ['Festive'];

        $items = [];

        foreach ($handcrafted as $index => $row) {
            $items[] = self::summary(
                id: self::ulid($index),
                title: $row[0],
                template: ['name' => $row[1], 'icon' => $row[2], 'category' => $row[3], 'available' => ! in_array($row[1], $unavailableTemplates, true)],
                tone: ['name' => $row[4], 'type' => $row[5], 'available' => ! in_array($row[4], $unavailableTones, true)],
                language: $row[6],
                snippet: $row[7],
                createdAt: $row[8],
                // The React article was edited after it was generated (design p20: "Last edited").
                updatedAt: $index === 1 ? '2026-11-22T09:31:00Z' : null,
            );
        }

        /** Older routine posts so history has more than one page (20 per page). */
        $weekly = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];

        for ($week = 0; $week < 14; $week++) {
            $day = $weekly[$week % 5];
            $date = sprintf('2026-%02d-%02dT03:00:00Z', 10 - intdiv($week, 8), 16 - ($week % 8) * 2);

            $items[] = self::summary(
                id: self::ulid(100 + $week),
                title: "{$day} special: barista's pick #".(30 - $week),
                template: ['name' => 'Instagram Caption', 'icon' => 'Image', 'category' => 'Social Media', 'available' => true],
                tone: ['name' => 'Shwe Café voice', 'type' => 'custom', 'available' => true],
                language: $week % 4 === 0 ? 'my' : 'en',
                snippet: "This {$day}'s barista pick is a honey-oat latte with a hint of cinnamon. Ask for it at the counter.",
                createdAt: $date,
            );
        }

        return $items;
    }

    /**
     * Detail view for one content item, or null when the id is unknown (ContentDetail).
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $id): ?array
    {
        foreach (self::items() as $item) {
            if ($item['id'] === $id) {
                return [...$item, 'content_html' => self::html($item)];
            }
        }

        return null;
    }

    /**
     * A History list row with its full text, used by the mock search only;
     * MockContentHistory removes the text before the rows reach the page
     * (D-050: Copy fetches it on demand).
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function listItem(array $item): array
    {
        $html = self::html($item);

        return [...$item, 'content_html' => $html, 'content_text' => self::plainText($html)];
    }

    /**
     * Plain text of the stored HTML with blocks on their own lines (B4.1 stores
     * it next to the HTML; Stage D keeps the saved `content_text`).
     */
    public static function plainText(string $html): string
    {
        $text = preg_replace('/<li>/i', '- ', $html) ?? $html;
        $text = preg_replace('#</(p|h1|h2|h3|li|ul|ol)>#i', "\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace("/\n{2,}/", "\n", $text) ?? $text);
    }

    /**
     * @param  array{name: string, icon: string, category: string, available: bool}  $template
     * @param  array{name: string, type: string, available: bool}  $tone
     * @return array<string, mixed>
     */
    private static function summary(string $id, string $title, array $template, array $tone, string $language, string $snippet, string $createdAt, ?string $updatedAt = null): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'template' => $template,
            'tone' => $tone,
            'language' => $language,
            'snippet' => $snippet,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt ?? $createdAt,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private static function html(array $item): string
    {
        if ($item['title'] === 'What is a React component?') {
            return '<h1>What is a React component?</h1>'
                .'<p>A <strong>component</strong> is a small, reusable piece of UI. A button, a product card, or an entire page can each be a component.</p>'
                .'<h2>Why components help</h2>'
                .'<ul><li>You build each piece once and reuse it.</li><li>Each piece is easier to test and change.</li><li>Teams can work on different pieces at the same time.</li></ul>'
                .'<h2>A tiny example</h2>'
                .'<p>Think of a component like a LEGO brick: small, reusable, and easy to snap together into something bigger.</p>'
                .'<h3>Key takeaway</h3>'
                .'<p>Start small: build one component, then compose your page from them. <a href="https://react.dev" target="_blank" rel="noopener noreferrer">Read the React docs</a>.</p>';
        }

        if ($item['language'] === 'my') {
            return '<h2>'.e($item['title']).'</h2><p>'.e($item['snippet']).'</p>'
                .'<p>အသေးစိတ်သိရှိလိုပါက ဆိုင်သို့ တိုက်ရိုက်ဆက်သွယ်မေးမြန်းနိုင်ပါသည်။ ကျေးဇူးတင်ပါသည်။</p>';
        }

        return '<p><strong>'.e($item['snippet']).'</strong></p>'
            .'<p>Visit us at Shwe Café, 42 Bo Aung Kyaw Street, Yangon, or order for delivery through our page.</p>'
            .'<p>#ShweCafe #YangonCoffee #ColdBrew</p>';
    }

    /** Deterministic fake ULID so links stay stable between reloads. */
    private static function ulid(int $seed): string
    {
        return '01JD'.strtoupper(str_pad(base_convert((string) (734_000 + $seed * 7_919), 10, 32), 22, '0', STR_PAD_LEFT));
    }
}
