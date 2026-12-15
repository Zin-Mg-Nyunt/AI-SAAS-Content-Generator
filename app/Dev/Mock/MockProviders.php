<?php

namespace App\Dev\Mock;

/**
 * Mock AI provider configuration and monitoring (shapes: resources/js/types/providers.ts).
 * One Gemini provider; exactly one model active for generation (HLD G-30). Preview-only.
 */
final class MockProviders
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function providers(): array
    {
        return [[
            'id' => 1,
            'driver' => 'gemini',
            'label' => 'Google Gemini (AI Studio)',
            'is_enabled' => true,
            'priority' => 1,
            'api_key_hint' => 'AIza…3kQ9',
            'base_url' => null,
        ]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function models(): array
    {
        return [
            ['id' => 1, 'provider_id' => 1, 'model_id' => 'gemini-2.5-flash', 'label' => 'Gemini 2.5 Flash', 'is_enabled' => true, 'user_description' => 'Balanced quality and speed', 'default_description' => 'Fast. Good for everyday content.', 'max_concurrency' => 1, 'rpm_limit' => 10, 'tpm_limit' => 250_000, 'rpd_limit' => 1_000, 'first_token_timeout_s' => 20, 'languages' => ['en', 'my'], 'max_output_tokens' => 8_192],
            ['id' => 2, 'provider_id' => 1, 'model_id' => 'gemini-2.5-flash-lite', 'label' => 'Gemini 2.5 Flash-Lite', 'is_enabled' => true, 'user_description' => 'Fast, best for everyday use', 'default_description' => 'Fast. Good for everyday content.', 'max_concurrency' => 1, 'rpm_limit' => 15, 'tpm_limit' => 250_000, 'rpd_limit' => 1_000, 'first_token_timeout_s' => 15, 'languages' => ['en', 'my'], 'max_output_tokens' => 8_192],
            ['id' => 3, 'provider_id' => 1, 'model_id' => 'gemini-2.0-flash', 'label' => 'Gemini 2.0 Flash', 'is_enabled' => false, 'user_description' => null, 'default_description' => 'Fast. Good for everyday content.', 'max_concurrency' => 1, 'rpm_limit' => 15, 'tpm_limit' => 1_000_000, 'rpd_limit' => 200, 'first_token_timeout_s' => 15, 'languages' => ['en'], 'max_output_tokens' => 8_192],
        ];
    }

    /**
     * The Generate form's model picker (ModelChoice[], D-069).
     *
     * @return list<array<string, mixed>>
     */
    public static function userChoices(): array
    {
        return [
            ['id' => 1, 'name' => 'gemini-2.5-flash', 'description' => 'Balanced quality and speed', 'languages' => ['en', 'my'], 'unavailable' => null],
            ['id' => 2, 'name' => 'gemini-2.5-flash-lite', 'description' => 'Fast, best for everyday use', 'languages' => ['en', 'my'], 'unavailable' => 'cooldown'],
        ];
    }

    /**
     * Current health per model (ModelHealth[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function health(): array
    {
        return [
            ['model_id' => 1, 'status' => 'healthy', 'since' => '2026-11-24T06:10:00Z', 'last_success_at' => '2026-11-24T09:14:20Z', 'last_failure_at' => '2026-11-24T07:42:00Z', 'last_observed_at' => '2026-11-24T09:14:20Z', 'cooldown_until' => null, 'active_requests' => 1, 'max_concurrency' => 1, 'requests_this_minute' => 3, 'requests_today' => 214, 'success_rate_last_hour' => 0.946, 'median_first_token_ms' => 1_200],
            ['model_id' => 2, 'status' => 'cooling_down', 'since' => '2026-11-24T09:10:00Z', 'last_success_at' => '2026-11-23T16:00:00Z', 'last_failure_at' => '2026-11-24T09:10:00Z', 'last_observed_at' => '2026-11-24T09:10:00Z', 'cooldown_until' => '2026-11-24T09:12:00Z', 'active_requests' => 0, 'max_concurrency' => 1, 'requests_this_minute' => 0, 'requests_today' => 6, 'success_rate_last_hour' => null, 'median_first_token_ms' => null],
            ['model_id' => 3, 'status' => 'disabled', 'since' => '2026-11-01T00:00:00Z', 'last_success_at' => '2026-10-31T22:10:00Z', 'last_failure_at' => null, 'last_observed_at' => '2026-10-31T22:10:00Z', 'cooldown_until' => null, 'active_requests' => 0, 'max_concurrency' => 1, 'requests_this_minute' => 0, 'requests_today' => 0, 'success_rate_last_hour' => null, 'median_first_token_ms' => null],
        ];
    }

    /**
     * Monitoring → Error history, newest first (ProviderErrorEntry[]); messages are redacted.
     *
     * @return list<array<string, mixed>>
     */
    public static function errors(): array
    {
        $rows = [
            ['2026-11-24T09:10:00Z', 'Gemini 2.5 Flash-Lite', 'rate_limit', 429, 'Quota exceeded for requests per minute.'],
            ['2026-11-24T07:42:00Z', 'Gemini 2.5 Flash', 'timeout', null, 'No first token within 20 s.'],
            ['2026-11-23T09:04:00Z', 'Gemini 2.5 Flash', 'rate_limit', 429, 'Quota exceeded for requests per minute.'],
            ['2026-11-22T13:20:00Z', 'Gemini 2.5 Flash', 'blocked', 200, 'Response blocked (finish reason SAFETY).'],
            ['2026-11-21T02:30:00Z', 'Gemini 2.5 Flash', 'server', 503, 'The model is overloaded. Please try again later.'],
            ['2026-11-19T18:05:00Z', 'Gemini 2.5 Flash', 'network', null, 'Connection reset by peer.'],
            ['2026-11-16T02:21:00Z', 'Gemini 2.5 Flash', 'auth', 403, 'API key not valid.'],
        ];

        return array_map(fn (array $row, int $index): array => [
            'id' => 800 - $index,
            'occurred_at' => $row[0],
            'model_label' => $row[1],
            'error_class' => $row[2],
            'http_status' => $row[3],
            'message' => $row[4],
            'generation_id' => $row[2] === 'auth' ? null : '01JDGEN'.str_pad((string) (88 - $index), 19, '0', STR_PAD_LEFT),
        ], $rows, array_keys($rows));
    }

    /**
     * Monitoring → Cooldown history, newest first (CooldownEvent[]).
     *
     * @return list<array<string, mixed>>
     */
    public static function cooldowns(): array
    {
        return [
            ['id' => 44, 'model_label' => 'Gemini 2.5 Flash-Lite', 'started_at' => '2026-11-24T09:10:00Z', 'ends_at' => '2026-11-24T09:12:00Z', 'reason' => 'Rate limit (429), retry hint 120 s', 'recovered_by' => null],
            ['id' => 43, 'model_label' => 'Gemini 2.5 Flash', 'started_at' => '2026-11-21T02:31:00Z', 'ends_at' => '2026-11-21T02:33:00Z', 'reason' => '3 consecutive failures (server 503)', 'recovered_by' => 'Next real call succeeded'],
            ['id' => 42, 'model_label' => 'Gemini 2.5 Flash', 'started_at' => '2026-11-16T02:21:00Z', 'ends_at' => '2026-11-16T02:22:00Z', 'reason' => 'Auth error (403): API key rejected', 'recovered_by' => 'Admin updated the API key'],
        ];
    }
}
