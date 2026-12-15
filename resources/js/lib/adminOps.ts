import type {
    ActivityLog,
    AdminLedgerEntry,
    AdminPayment,
    MonitoringRange,
} from '@/types';

/** Admin Transactions, Activity Logs and AI Providers helpers (HLD A7). */

export function signedCredits(value: number): string {
    return value > 0 ? `+${value}` : value < 0 ? `−${Math.abs(value)}` : '0';
}

export function shortId(id: string): string {
    return `#${id.slice(-6)}`;
}

export function ledgerReference(entry: AdminLedgerEntry): string {
    if (entry.type === 'admin_adjustment') {
        const label = entry.amount > 0 ? 'Compensation (+)' : 'Correction (−)';

        return entry.reason ? `${label} · ${entry.reason}` : label;
    }

    if (entry.type === 'signup_bonus') {
        return 'Email verified';
    }

    if (entry.reference_id === null) {
        return '—';
    }

    return entry.reference_type === 'generation'
        ? `Generation ${shortId(entry.reference_id)}`
        : `Payment #${entry.reference_id}`;
}

export function ledgerActor(entry: AdminLedgerEntry): string {
    if (entry.admin_name) {
        return entry.admin_name;
    }

    if (entry.type === 'purchase') {
        return 'Stripe webhook';
    }

    return entry.type === 'account_deletion_forfeit'
        ? 'Account deletion'
        : 'System';
}

export type CreditOutcome = {
    text: string;
    tone: 'success' | 'warning' | 'danger' | 'muted';
};

/** What happened to the credits of a payment (HLD B3.4, F-Q2). */
export function creditOutcome(payment: AdminPayment): CreditOutcome {
    if (payment.status === 'paid') {
        return payment.credit_outcome === 'not_granted_account_deleted'
            ? { text: 'Not granted · account deleted', tone: 'danger' }
            : { text: `+${payment.credits} granted`, tone: 'success' };
    }

    if (payment.status === 'pending') {
        return payment.stripe_paid_detected_at
            ? { text: 'Stripe reports paid · needs review', tone: 'danger' }
            : { text: 'Not yet', tone: 'muted' };
    }

    return { text: '0', tone: 'muted' };
}

export type ChangeRow = { field: string; before: string; after: string };

const show = (value: unknown): string =>
    value === undefined || value === null
        ? '—'
        : typeof value === 'string'
          ? value
          : JSON.stringify(value);

/** Only the fields that differ; secrets arrive already redacted (C7.5). */
export function changedFields(
    log: Pick<ActivityLog, 'before' | 'after'>,
): ChangeRow[] {
    const before = log.before ?? {};
    const after = log.after ?? {};

    return [...new Set([...Object.keys(before), ...Object.keys(after)])]
        .map((field) => ({
            field,
            before: show(before[field]),
            after: show(after[field]),
        }))
        .filter(
            (row) => row.before !== row.after || row.before === '[redacted]',
        );
}

export const MONITORING_RANGES: { value: MonitoringRange; label: string }[] = [
    { value: '1h', label: '1 h' },
    { value: '24h', label: '24 h' },
    { value: '7d', label: '7 d' },
    { value: '30d', label: '30 d' },
];

export function seconds(ms: number | null): string {
    return ms === null ? '—' : `${(ms / 1000).toFixed(1)} s`;
}

export function percent(rate: number | null): string {
    return rate === null ? '—' : `${(rate * 100).toFixed(1)}%`;
}

export type ModelFields = {
    model_id: string;
    label: string;
    is_enabled: boolean;
    user_description: string;
    max_concurrency: string;
    rpm_limit: string;
    tpm_limit: string;
    rpd_limit: string;
    first_token_timeout_s: string;
    en: boolean;
    my: boolean;
};

export type ProviderFields = {
    label: string;
    /** Write-only: blank keeps the stored key. */
    api_key: string;
    priority: string;
    is_enabled: boolean;
};

type Errors<T> = Partial<Record<keyof T, string>>;

const positive = (text: string) => /^\d+$/.test(text.trim()) && +text > 0;

export function validateProvider(
    fields: ProviderFields,
    creating: boolean,
): Errors<ProviderFields> {
    const errors: Errors<ProviderFields> = {};

    if (fields.label.trim() === '') {
        errors.label = 'Enter a label.';
    }

    if (creating && fields.api_key.trim() === '') {
        errors.api_key = 'Enter the API key.';
    }

    if (!positive(fields.priority)) {
        errors.priority = 'Enter a whole number above zero.';
    }

    return errors;
}

/** Config models that have no row yet; one that was just saved drops out at once. */
export function notSetUp<T extends { model_id: string }>(
    available: T[],
    models: { model_id: string }[],
): T[] {
    return available.filter(
        (item) => !models.some((model) => model.model_id === item.model_id),
    );
}

export function validateModel(
    fields: ModelFields,
    options: { takenIds: string[]; timeoutMin: number; timeoutMax: number },
): Errors<ModelFields> {
    const errors: Errors<ModelFields> = {};
    const id = fields.model_id.trim();

    if (id === '') {
        errors.model_id = 'Enter the model id.';
    } else if (options.takenIds.includes(id)) {
        errors.model_id = 'This model is already configured.';
    }

    if (!positive(fields.max_concurrency)) {
        errors.max_concurrency = 'Enter a whole number above zero.';
    }

    // Users can choose every model that is on, and one without limits could not run (D-070).
    for (const key of ['rpm_limit', 'tpm_limit', 'rpd_limit'] as const) {
        const blank = fields[key].trim() === '';

        if (blank ? fields.is_enabled : !positive(fields[key])) {
            errors[key] = blank
                ? 'Needed while the model is active.'
                : 'Enter a whole number above zero.';
        }
    }

    const timeout = Number(fields.first_token_timeout_s);

    if (
        !positive(fields.first_token_timeout_s) ||
        timeout < options.timeoutMin ||
        timeout > options.timeoutMax
    ) {
        errors.first_token_timeout_s = `Must be between ${options.timeoutMin} and ${options.timeoutMax} seconds.`;
    }

    if (!fields.en && !fields.my) {
        errors.en = 'Choose at least one language.';
    }

    return errors;
}
