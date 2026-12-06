<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\TemplateCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Starting categories and templates. The fixed platform instruction (output
 * format, language) is added by the prompt builder, not here (HLD C4.3).
 * Runs only while there is no category at all, so admin edits are never undone.
 */
class TemplateSeeder extends Seeder
{
    public function run(): void
    {
        if (TemplateCategory::query()->exists()) {
            return;
        }

        $position = 0;

        foreach ($this->catalog() as $categoryName => $templates) {
            $category = TemplateCategory::query()->create([
                'name' => $categoryName,
                'slug' => Str::slug($categoryName),
                'sort_order' => ++$position,
            ]);

            foreach ($templates as $template) {
                $category->templates()->create([...$template, 'slug' => Str::slug($template['name'])]);
            }
        }
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function catalog(): array
    {
        return [
            'Social Media' => [
                [
                    'name' => 'Facebook Post',
                    'icon' => 'MessageSquare',
                    'sort_order' => 1,
                    'description' => 'An engaging post with a hook, body and call to action, sized for the feed.',
                    'system_prompt' => 'Write one Facebook post about the topic. Open with a hook in the first line, follow with two or three short paragraphs, and end with a clear call to action. Keep it under 150 words and add at most three hashtags.',
                ],
                [
                    'name' => 'Instagram Caption',
                    'icon' => 'Image',
                    'sort_order' => 2,
                    'description' => 'A short caption with line breaks and relevant hashtags.',
                    'system_prompt' => 'Write one Instagram caption about the topic. Start with an attention-grabbing line, use short lines with breaks, and keep the body under 80 words. Finish with five to ten relevant hashtags.',
                ],
                [
                    'name' => 'TikTok Video Script',
                    'icon' => 'Video',
                    'sort_order' => 3,
                    'description' => 'A 30–60 second script with a strong opening hook and scene cues.',
                    'system_prompt' => 'Write one TikTok script of 30 to 60 seconds about the topic. Give the hook for the first three seconds, then numbered scenes with what is shown and what is said, and end with a call to action.',
                ],
                [
                    'name' => 'LinkedIn Post',
                    'icon' => 'Briefcase',
                    'sort_order' => 4,
                    'description' => 'A professional post that shares an insight and invites discussion.',
                    'system_prompt' => 'Write one LinkedIn post about the topic. Share one concrete insight, support it with a short example, and end with a question that invites comments. Keep it under 200 words.',
                ],
                [
                    'name' => 'Hashtag Generator',
                    'icon' => 'Hash',
                    'sort_order' => 13,
                    'description' => 'A focused set of hashtags grouped by reach and relevance.',
                    'system_prompt' => 'Suggest hashtags for the topic in three groups headed Broad, Niche and Specific, with five to eight hashtags in each. Do not invent statistics about their reach.',
                ],
            ],
            'Blog' => [
                [
                    'name' => 'Blog Article Writer',
                    'icon' => 'Newspaper',
                    'sort_order' => 5,
                    'description' => 'A structured, SEO-friendly article with headings and a clear takeaway.',
                    'system_prompt' => 'Write one blog article about the topic with a title, a short introduction, three to five sections with headings, and a closing takeaway. Aim for 600 to 800 words and use plain language.',
                ],
                [
                    'name' => 'Blog Outline',
                    'icon' => 'ListTree',
                    'sort_order' => 6,
                    'description' => 'A section-by-section outline you can expand into a full article.',
                    'system_prompt' => 'Write an outline for a blog article about the topic: a working title, then each section heading with two to four bullet points saying what it covers.',
                ],
                [
                    'name' => 'SEO Meta Description',
                    'icon' => 'Search',
                    'sort_order' => 14,
                    'description' => 'A 150-character meta description that earns the click.',
                    'system_prompt' => 'Write one meta description for a page about the topic. Use at most 150 characters, state the benefit to the reader and avoid clickbait.',
                ],
            ],
            'E-commerce' => [
                [
                    'name' => 'Product Description',
                    'icon' => 'ShoppingBag',
                    'sort_order' => 7,
                    'description' => 'Benefit-led copy for a product page, with key features and specs.',
                    'system_prompt' => 'Write one product description. Lead with the main benefit, add a short paragraph and a bullet list of key features. Use only facts given in the topic; do not invent specifications, prices or certifications.',
                ],
                [
                    'name' => 'Product Title Ideas',
                    'icon' => 'Tag',
                    'sort_order' => 8,
                    'description' => 'Ten clear, searchable product title options.',
                    'system_prompt' => 'Give ten product title options for the topic as a numbered list. Each is clear, searchable and under 70 characters, with no invented features.',
                ],
            ],
            'Email' => [
                [
                    'name' => 'Promotional Email',
                    'icon' => 'Mail',
                    'sort_order' => 9,
                    'description' => 'Subject line, preview text and body for a sale or launch email.',
                    'system_prompt' => 'Write one promotional email about the topic: a subject line, preview text, then a short body with one call to action. Do not invent discounts, dates or terms.',
                ],
                [
                    'name' => 'Newsletter Intro',
                    'icon' => 'Inbox',
                    'sort_order' => 10,
                    'description' => 'A warm opening paragraph for your weekly or monthly newsletter.',
                    'system_prompt' => 'Write one opening paragraph for a newsletter about the topic. Keep it warm, under 100 words, and lead the reader into the rest of the issue.',
                ],
                [
                    'name' => 'Welcome Email',
                    'icon' => 'MailOpen',
                    'sort_order' => 15,
                    'description' => 'A warm onboarding email for new customers or subscribers.',
                    'system_prompt' => 'Write one welcome email: a subject line, a greeting, what the reader can expect, and one next step. Keep it under 150 words.',
                ],
            ],
            'Ads' => [
                [
                    'name' => 'Facebook Ad Copy',
                    'icon' => 'Target',
                    'sort_order' => 11,
                    'description' => 'Primary text, headline and description for a Meta ad.',
                    'system_prompt' => 'Write one Meta ad for the topic with three labelled parts: Primary text (under 125 characters), Headline (under 40 characters) and Description (under 30 characters). Make no unverifiable claims.',
                ],
                [
                    'name' => 'Google Ads Headlines',
                    'icon' => 'Megaphone',
                    'sort_order' => 12,
                    'description' => 'Fifteen short headlines within Google Ads character limits.',
                    'system_prompt' => 'Write fifteen Google Ads headlines for the topic as a numbered list. Each has at most 30 characters including spaces and no exclamation marks.',
                ],
            ],
            'Business' => [
                [
                    'name' => 'Business Proposal Intro',
                    'icon' => 'Presentation',
                    'sort_order' => 16,
                    'description' => 'A persuasive opening section for a business proposal.',
                    'system_prompt' => 'Write the opening section of a business proposal about the topic: the client need, the proposed approach and the expected benefit. Keep it under 250 words and mark unknown details with [placeholders].',
                ],
                [
                    'name' => 'Company Announcement',
                    'icon' => 'Building2',
                    'sort_order' => 17,
                    'description' => 'A clear internal or public announcement with key details.',
                    'system_prompt' => 'Write one company announcement about the topic: a headline, what is happening, who is affected, when, and what to do next. Mark unknown details with [placeholders].',
                ],
                [
                    'name' => 'Press Release',
                    'icon' => 'FileText',
                    'sort_order' => 18,
                    'description' => 'A news-style release with headline, dateline and boilerplate.',
                    'system_prompt' => 'Write one press release about the topic: headline, dateline, lead paragraph, two body paragraphs, a quote and a boilerplate. Mark names, dates, places and quotes you were not given with [placeholders].',
                ],
                [
                    'name' => 'Job Description',
                    'icon' => 'UserRoundSearch',
                    'sort_order' => 19,
                    'description' => 'A role description with responsibilities and requirements.',
                    'system_prompt' => 'Write one job description with a summary, responsibilities, requirements and how to apply. Use inclusive language and mark unknown details with [placeholders].',
                ],
            ],
        ];
    }
}
