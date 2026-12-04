<?php

/*
 * AI provider settings, developer-controlled only (HLD C4, Part E). Values
 * marked "Starting value" in the HLD are tuned after launch. API keys are not
 * here: they are stored encrypted in the database (HLD C4.2).
 */
return [

    // MVP/v1 rule (G-30): one request, one model call, no retry or backup call.
    'max_model_calls_per_request' => 1,

    // Driver name => class. GeminiDriver is registered in Stage C phase 6.
    'drivers' => [],

    'gemini' => [
        // Model id => ['max_output_tokens' => ..., 'thinking' => ...], filled in
        // phase 6 from the model's documented limits; ids are not fixed (C4.2).
        'models' => [],

        // Optional override of a model's max_output_tokens (G-32).
        'max_output_tokens' => ((int) env('GEMINI_MAX_OUTPUT_TOKENS')) ?: null,
    ],

    // Seconds. The first-token timeout is set per model by the admin.
    'timeouts' => [
        'connect' => 5, // waiting time to connect provider after request is sent
        'stream_idle' => 30, // waiting time for the provider to stream the response between chunks
        'total' => 150, // total timeout for the request
    ],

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
        'no_recent_traffic_minutes' => 30, // if the provider has no recent traffic for 30 minutes, it is considered unhealthy
    ],

];
