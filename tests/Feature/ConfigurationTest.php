<?php

/*
 * Stage C phase 0: the developer configuration holds the HLD rules (Part E,
 * C4, C5) that later phases depend on.
 */

it('allows exactly one model call per request', function () {
    expect(config('ai.max_model_calls_per_request'))->toBe(1);
});

it('keeps the timeouts in order so a run is never delivered twice', function () {
    expect(config('ai.timeouts.total'))->toBeLessThan(config('generation.job_timeout'))
        ->and(config('generation.job_timeout'))->toBeLessThan(config('generation.worker_timeout'))
        ->and(config('generation.worker_timeout'))->toBeLessThan(config('queue.connections.database.retry_after'));
});

it('has the HLD starting limits', function () {
    expect(config('generation.rate_limits'))->toBe(['generate' => 6, 'tracking' => 120, 'stream' => 10])
        ->and(config('generation.prompt_max_length'))->toBe(2000)
        ->and(config('generation.queue_wait_expiry_seconds'))->toBe(300)
        ->and(config('generation.stream.replay_retention_minutes'))->toBe(10)
        ->and(config('ai.health.cooldown_steps'))->toBe([60, 120, 300, 900]);
});

it('has no setting for active generations per user', function () {
    expect(config('generation'))->not->toHaveKey('max_active_per_user');
});
