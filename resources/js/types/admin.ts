/**
 * Admin contracts (HLD A7, C2: user_suspensions, login_events, admin_activity_logs, error_logs, contact_messages).
 * Nothing here carries prompts or generated text (HLD G-9).
 */

export type UserRole = 'user' | 'admin' | 'superadmin';

export type AccountStatus = 'active' | 'unverified' | 'suspended';

export type SignInMethod = 'password' | 'google';

/** User Management table row. */
export type AdminUserRow = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    status: AccountStatus;
    /** End of a temporary suspension; null when permanent or not suspended. */
    suspended_until: string | null;
    sign_in_methods: SignInMethod[];
    two_factor_enabled: boolean;
    available_credits: number;
    generations_count: number;
    created_at: string;
};

export type Suspension = {
    id: number;
    type: 'temporary' | 'permanent';
    starts_at: string;
    ends_at: string | null;
    reason: string;
    admin_name: string;
    ended_at: string | null;
    end_reason: string | null;
};

export type LoginEventType = 'login' | 'failed' | 'logout' | 'google';

export type LoginEvent = {
    id: number;
    type: LoginEventType;
    ip: string;
    user_agent: string;
    created_at: string;
};

export type ActivityLog = {
    id: number;
    admin_name: string;
    action: string;
    target_type: string;
    target_id: number | string | null;
    /** e.g. "Template #12 Blog Article Writer" or "Deleted user #42". */
    target_label: string;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    ip: string;
    created_at: string;
};

export type ErrorLevel = 'info' | 'warning' | 'error' | 'critical';

export type ErrorCategory =
    | 'app'
    | 'auth'
    | 'payment'
    | 'provider'
    | 'generation';

/** System Errors tab: one row per fingerprint, redacted context only. */
export type ErrorLogGroup = {
    id: number;
    level: ErrorLevel;
    category: ErrorCategory;
    message: string;
    first_seen: string;
    last_seen: string;
    count: number;
    alert_sent: boolean;
    context: Record<string, string | number | null>;
};

export type ContactMessageStatus = 'new' | 'read';

export type ContactMessage = {
    id: number;
    name: string;
    email: string;
    subject: string;
    message: string;
    status: ContactMessageStatus;
    created_at: string;
};
