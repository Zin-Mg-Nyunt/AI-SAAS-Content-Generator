<?php

use App\Domain\Providers\Drivers\GeminiDriver;

/*
 * AI provider settings, developer-controlled only (HLD C4, Part E). Values
 * marked "Starting value" in the HLD are tuned after launch. API keys are not
 * here: they are stored encrypted in the database (HLD C4.2).
 */
return [

    // MVP/v1 rule (G-30): one request, one model call, no retry or backup call.
    'max_model_calls_per_request' => 1,

    // Driver name => class; the admin form offers only these (HLD C4.2).
    'drivers' => [
        'gemini' => GeminiDriver::class,
    ],

    'gemini' => [
        // The model the seeder creates, off until the admin turns it on (D-045). Free-tier only:
        // the id is an environment value, never repeated elsewhere in the code.
        'default_model' => env('GEMINI_MODEL_ID', 'gemini-3.5-flash-lite'),

        // Model id => developer settings (HLD C4.2, G-32; D-046). A model missing here can't be
        // called: there is no default output budget. gemini-3.5-flash-lite: output limit 65,536
        // per Google's model page; 16,384 chosen by the owner. Thinking levels: minimal, low,
        // medium, high; minimal is the model default ("near-off", lowest latency).
        // `description` is what users see under the model id until the admin writes another (D-071).
        'models' => [
            env('GEMINI_MODEL_ID', 'gemini-3.5-flash-lite') => [
                'description' => 'Fast. Good for everyday content.',
                'max_output_tokens' => 16384,
                'thinking_level' => 'minimal',
            ],
            'gemini-3.8-flash' => [
                'description' => 'Newest model. Thinks before it writes, so it starts slower.',
                'max_output_tokens' => 16384,
            ],
            'gemini-3.6-flash' => [
                'description' => 'Thinks before it writes, so it starts slower.',
                'max_output_tokens' => 16384,
            ],
            'gemini-3.1-flash-lite' => [
                'description' => 'Fast and light. Good for short, simple content.',
                'max_output_tokens' => 16384,
            ],
        ],

        'base_url' => 'https://generativelanguage.googleapis.com/v1beta',

        // Optional override of a model's max_output_tokens (G-32).
        'max_output_tokens' => ((int) env('GEMINI_MAX_OUTPUT_TOKENS')) ?: null,
    ],

    // Seconds. The first-token timeout is set per model by the admin.
    'timeouts' => [
        'connect' => 5, // waiting time to connect provider after request is sent
        'stream_idle' => 30, // waiting time for the provider to stream the response between chunks
        'total' => 150, // total timeout for the request
        // How often a blocked read wakes up, so the worker can check cancel and the timeouts
        // (HLD C5.1: about every 1 s while waiting for the first token).
        'poll' => 1,
    ],

    // A concurrency lease outlives the longest call (total timeout) with a margin; a crashed
    // worker's lease then expires on its own (HLD C4.5).
    'lease_seconds' => 180,

    // Daily quotas (RPD) reset at midnight in this timezone (Gemini rate-limit docs).
    'quota_day_timezone' => 'America/Los_Angeles',

    'health' => [
        // Unhealthy after this many failures in a row, or when at least
        // `failure_ratio` of the last `sample_size` calls in the window failed.
        'consecutive_failures' => 3, // if fails 3 times consecutively, the provider is considered unhealthy
        'failure_ratio' => 0.5, // if more than 50% of the last 10 requests failed, the provider is considered unhealthy
        'sample_size' => 10, // check the health of the provider last 10 requests
        'window_minutes' => 5, // check the health of the provider every 5 minutes
        // Seconds; each repeat takes the next step.
        'cooldown_steps' => [60, 120, 300, 900], // first time unhealty, wait 1 minute, then 2 minutes, then 5 minutes, then 15 minutes
        // Used for a 429 without a retry hint.
        'rate_limit_cooldown' => 60, // wait 1 minute if the provider response code is 429 too many requests
        'no_recent_traffic_minutes' => 30, // after 30 minutes without a call the stored status is labelled "No recent traffic" (not unhealthy)
        // A new failure cooldown within this many minutes of the last one takes the next step.
        'cooldown_repeat_minutes' => 60,
    ],

];
