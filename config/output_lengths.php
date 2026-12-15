<?php

/*
 * Output lengths users choose from, developer-controlled (D-071). A template uses its own row in
 * `templates` (by slug), else its category's row (by slug), else `default`. A length that is
 * missing from a row isn't offered: Blog and E-commerce have no Short. Every row needs `medium`,
 * the length the form starts with.
 *
 * The text is shown to the user and sent to the AI model as the target. Word counts are targets,
 * not hard limits. Templates whose output isn't measured in words use items or characters.
 */
return [

    'default' => ['short' => '50–100 words', 'medium' => '150–250 words', 'long' => '400–600 words'],

    'categories' => [
        'social-media' => ['short' => '50–100 words', 'medium' => '150–200 words', 'long' => '250–300 words'],
        'blog' => ['medium' => '600–800 words', 'long' => '1,000–1,400 words'],
        'e-commerce' => ['medium' => '120–200 words', 'long' => '250–400 words'],
        'email' => ['short' => '50–100 words', 'medium' => '120–200 words', 'long' => '250–400 words'],
        'ads' => ['short' => '20–40 words', 'medium' => '50–90 words', 'long' => '100–150 words'],
        'business' => ['short' => '80–120 words', 'medium' => '180–250 words', 'long' => '350–500 words'],
    ],

    'templates' => [
        // Social media
        'instagram-caption' => ['short' => '20–40 words', 'medium' => '50–80 words', 'long' => '100–150 words'],
        'tiktok-video-script' => ['short' => '15–30 seconds of video', 'medium' => '30–45 seconds of video', 'long' => '45–60 seconds of video'],
        'linkedin-post' => ['short' => '50–100 words', 'medium' => '120–200 words', 'long' => '250–350 words'],
        'hashtag-generator' => ['short' => '9 hashtags, 3 in each group', 'medium' => '15 hashtags, 5 in each group', 'long' => '24 hashtags, 8 in each group'],

        // Blog: no Short
        'blog-outline' => ['medium' => '4–5 sections', 'long' => '7–9 sections'],
        'seo-meta-description' => ['medium' => '100–120 characters', 'long' => '130–150 characters'],

        // E-commerce: no Short
        'product-title-ideas' => ['medium' => '10 title options', 'long' => '20 title options'],

        // Email
        'newsletter-intro' => ['short' => '30–50 words', 'medium' => '60–100 words', 'long' => '120–180 words'],

        // Ads
        'facebook-ad-copy' => ['short' => 'primary text up to 60 characters', 'medium' => 'primary text up to 90 characters', 'long' => 'primary text up to 125 characters'],
        'google-ads-headlines' => ['short' => '5 headlines', 'medium' => '10 headlines', 'long' => '15 headlines'],

        // Business: these need room for every required part, so no Short
        'press-release' => ['medium' => '300–400 words', 'long' => '500–700 words'],
        'job-description' => ['medium' => '250–400 words', 'long' => '500–700 words'],
    ],

];
