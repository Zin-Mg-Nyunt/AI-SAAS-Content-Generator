import type {
    ActivityLog,
    ErrorCategory,
    ErrorLevel,
    ErrorLogGroup,
} from '../admin';
import type {
    AdminLedgerEntry,
    AdminPayment,
    LedgerType,
    PaymentStatus,
} from '../billing';
import type { Paginated } from '../pagination';
import type {
    AiModel,
    AiProvider,
    CooldownEvent,
    ErrorClass,
    ModelHealth,
    ProviderErrorEntry,
} from '../providers';

export type AdminTransactionsPageProps = {
    filters: {
        tab: 'ledger' | 'payments';
        q: string | null;
        type: LedgerType | null;
        status: PaymentStatus | null;
        from: string | null;
        to: string | null;
    };
    ledger: Paginated<AdminLedgerEntry>;
    payments: Paginated<AdminPayment>;
    /** Accounts that no longer exist are not linked. */
    deletedUserIds: number[];
};

export type ActivityLogsPageProps = {
    filters: {
        tab: 'activity' | 'errors';
        admin: string | null;
        action: string | null;
        target: string | null;
        level: ErrorLevel | null;
        category: ErrorCategory | null;
        critical: boolean;
        from: string | null;
        to: string | null;
    };
    logs: Paginated<ActivityLog>;
    errors: Paginated<ErrorLogGroup>;
    options: { admins: string[]; actions: string[]; targets: string[] };
};

export type ProviderTab = 'overview' | 'configuration' | 'monitoring';

export type MonitoringRange = '1h' | '24h' | '7d' | '30d';

export type ProviderTest = {
    ok: boolean;
    latency_ms: number | null;
    at: string;
};

export type ProviderAttempt = {
    id: number;
    occurred_at: string;
    /** null for an admin Test Connection (kept out of user metrics). */
    generation_id: string | null;
    outcome: 'completed' | 'incomplete' | 'failed' | 'test_ok';
    first_token_ms: number | null;
    total_ms: number;
    input_tokens: number | null;
    output_tokens: number | null;
    error_class: string | null;
    http_status: number | null;
};

export type RequestBucket = {
    start: string;
    completed: number;
    incomplete: number;
    failed: number;
    rate_limited: number;
};

export type ProviderMonitoring = {
    range: MonitoringRange;
    model_id: number;
    /** Size of one bar. */
    unit: 'minute' | 'hour' | 'day' | 'week';
    buckets: RequestBucket[];
    first_token_ms: { median: number | null; p95: number | null };
    total_ms: { average: number | null; p95: number | null };
    attempts: number;
    success_rate: number | null;
    failures: { error_class: ErrorClass; count: number }[];
    errors: ProviderErrorEntry[];
    cooldowns: CooldownEvent[];
};

export type AvailableModel = {
    model_id: string;
    default_description: string | null;
    max_output_tokens: number;
};

export type AdminProvidersPageProps = {
    tab: ProviderTab;
    providers: (AiProvider & { last_test: ProviderTest | null })[];
    models: AiModel[];
    /** In config/ai.php but without a row yet: shown as "Not set up". */
    availableModels: AvailableModel[];
    health: ModelHealth[];
    queue: { active: number; length: number; oldest_wait_s: number | null };
    attempts: ProviderAttempt[];
    monitoring: ProviderMonitoring;
    limits: { timeoutMin: number; timeoutMax: number };
};
