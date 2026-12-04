<?php

/*
 * Generation limits and timings, developer-controlled (HLD C5, C6, Part E).
 * There is no "active generations per user" setting: the limit of one is fixed
 * by the unique generations.active_user_id column (D-028). Admin-editable
 * values (signup bonus, generation cost) live in the settings table.
 */
return [

    // Characters.
    'prompt_max_length' => 2000,
    'custom_tone_sample' => ['min' => 50, 'max' => 3000],

    // Requests per user per minute.
    'rate_limits' => [
        'generate' => ((int) env('GENERATION_RATE_PER_MINUTE')) ?: 6,
        // Status, stream opens, acknowledge and cancel (D-026).
        'tracking' => 120,
    ],

    // Queued longer than this without a worker => expired, credit released.
    'queue_wait_expiry_seconds' => 300,

    // Seconds. total AI timeout (config/ai.php) < job < worker < queue
    // retry_after (config/queue.php), so no run is delivered twice (F-02).
    'job_timeout' => 170,
    'worker_timeout' => 180,

    'watchdog' => [
        'interval_seconds' => 30, // check the health of the worker every 30 seconds
        'stale_heartbeat_seconds' => 60, // heartbeat meaning is worker is still running
    ],

    // Status polling of a queued generation.
    'queued_poll_seconds' => 2, // browser checks generation status every 2 seconds from queue

    // How often the worker looks for a cancel while waiting for the first token.
    'cancel_check_ms' => 1000,

    'stream' => [
        // A chunk is written when either limit is reached.
        'flush_ms' => 250,
        'flush_chars' => 200,
        // Replayable this long after the generation ends, then purged (D-025).
        'replay_retention_minutes' => 10,
        'purge_every_minutes' => 10,
        // SSE endpoint (HLD range 300–500 ms).
        'poll_ms' => 400,
        'max_connection_seconds' => 60,
    ],

    // Unseen outcomes that ended within this window are announced once (D-024).
    'background_notice_hours' => 24,

    'history_page_size' => 20,

];
