import type { OutputLanguage } from './catalog';

/**
 * AI provider contracts (HLD C2: ai_providers, ai_provider_models, provider_health_*; C4).
 * Credentials are never sent to the browser; only a masked hint.
 */

export type ProviderDriver = 'gemini';

export type HealthStatus =
    | 'healthy'
    | 'unhealthy'
    | 'cooling_down'
    | 'disabled';

export type AiProvider = {
    id: number;
    driver: ProviderDriver;
    label: string;
    is_enabled: boolean;
    priority: number;
    /** e.g. "AIza…3kQ9"; null when no key is set. */
    api_key_hint: string | null;
    base_url: string | null;
};

export type AiModel = {
    id: number;
    provider_id: number;
    model_id: string;
    label: string;
    /** The one switch: users can choose every model that is on (D-070). */
    is_enabled: boolean;
    user_description: string | null;
    /** From config/ai.php; users see it while `user_description` is empty. */
    default_description: string | null;
    max_concurrency: number;
    rpm_limit: number | null;
    tpm_limit: number | null;
    rpd_limit: number | null;
    first_token_timeout_s: number;
    languages: OutputLanguage[];
    /** Developer config (HLD G-32); shown read-only. */
    max_output_tokens: number;
};

export type ModelHealth = {
    model_id: number;
    status: HealthStatus;
    since: string;
    last_success_at: string | null;
    last_failure_at: string | null;
    last_observed_at: string | null;
    cooldown_until: string | null;
    active_requests: number;
    max_concurrency: number;
    requests_this_minute: number;
    requests_today: number;
    success_rate_last_hour: number | null;
    median_first_token_ms: number | null;
};

export type ErrorClass =
    | 'timeout'
    | 'rate_limit'
    | 'server'
    | 'auth'
    | 'invalid_request'
    | 'blocked'
    | 'network'
    | 'empty_output'
    | 'invalid_response';

/** Monitoring → Error history row. */
export type ProviderErrorEntry = {
    id: number;
    occurred_at: string;
    model_label: string;
    error_class: ErrorClass;
    http_status: number | null;
    message: string;
    generation_id: string | null;
};

/** Monitoring → Cooldown history row. */
export type CooldownEvent = {
    id: number;
    model_label: string;
    started_at: string;
    ends_at: string;
    reason: string;
    recovered_by: string | null;
};
