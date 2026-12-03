/**
 * Status badge catalog (Design System PDF, "Status badges (catalog)").
 * Every badge shows a dot and a word, never colour alone.
 */
export type StatusTone =
    | 'success'
    | 'warning'
    | 'danger'
    | 'info'
    | 'neutral'
    | 'critical';

export type StatusDefinition = {
    label: string;
    tone: StatusTone;
};

export const statusCatalog = {
    generation: {
        queued: { label: 'Queued', tone: 'info' },
        processing: { label: 'Processing', tone: 'info' },
        streaming: { label: 'Streaming', tone: 'info' },
        completed: { label: 'Completed', tone: 'success' },
        incomplete: { label: 'Incomplete', tone: 'warning' },
        failed: { label: 'Failed', tone: 'danger' },
        cancelled: { label: 'Cancelled', tone: 'neutral' },
        expired: { label: 'Expired', tone: 'neutral' },
    },
    payment: {
        pending: { label: 'Pending', tone: 'warning' },
        paid: { label: 'Paid', tone: 'success' },
        failed: { label: 'Failed', tone: 'danger' },
    },
    ledger: {
        purchase: { label: 'Purchase', tone: 'neutral' },
        generation: { label: 'Generation', tone: 'neutral' },
        // Billing History row text: "Cancelled generation (output had started)" (HLD C3, D-028).
        generation_cancelled: {
            label: 'Cancelled generation',
            tone: 'neutral',
        },
        signup_bonus: { label: 'Signup Bonus', tone: 'neutral' },
        admin_adjustment: { label: 'Admin Adjustment', tone: 'neutral' },
        account_deletion_forfeit: {
            label: 'Account deletion forfeit',
            tone: 'neutral',
        },
    },
    account: {
        active: { label: 'Active', tone: 'success' },
        unverified: { label: 'Unverified', tone: 'warning' },
        suspended: { label: 'Suspended', tone: 'danger' },
        admin: { label: 'Admin', tone: 'info' },
    },
    health: {
        healthy: { label: 'Healthy', tone: 'success' },
        unhealthy: { label: 'Unhealthy', tone: 'danger' },
        cooling_down: { label: 'Cooling Down', tone: 'warning' },
        disabled: { label: 'Disabled', tone: 'neutral' },
    },
    accountEvent: {
        login: { label: 'Login', tone: 'success' },
        failed: { label: 'Failed login', tone: 'warning' },
        logout: { label: 'Logout', tone: 'neutral' },
        suspended: { label: 'Suspended', tone: 'danger' },
        suspension_ended: { label: 'Suspension ended', tone: 'neutral' },
    },
    message: {
        new: { label: 'New', tone: 'info' },
        read: { label: 'Read', tone: 'neutral' },
    },
    errorLevel: {
        info: { label: 'Info', tone: 'info' },
        warning: { label: 'Warning', tone: 'warning' },
        error: { label: 'Error', tone: 'danger' },
        critical: { label: 'Critical', tone: 'critical' },
    },
} as const satisfies Record<string, Record<string, StatusDefinition>>;

export type StatusDomain = keyof typeof statusCatalog;

export type StatusKey<TDomain extends StatusDomain> =
    keyof (typeof statusCatalog)[TDomain];

/** Look up a status; unknown values fall back to a neutral badge with the raw value. */
export function resolveStatus(
    domain: StatusDomain,
    status: string,
): StatusDefinition {
    const definitions: Record<string, StatusDefinition> = statusCatalog[domain];

    return definitions[status] ?? { label: status, tone: 'neutral' };
}
