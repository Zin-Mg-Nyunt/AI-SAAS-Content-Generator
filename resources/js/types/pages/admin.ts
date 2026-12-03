import type {
    AccountStatus,
    ActivityLog,
    AdminUserRow,
    ContactMessage,
    ContactMessageStatus,
    SignInMethod,
    Suspension,
} from '../admin';
import type { AdminCreditPackage, LedgerType } from '../billing';
import type {
    AdminSystemTone,
    AdminTemplate,
    TemplateCategory,
} from '../catalog';
import type { AdminGenerationMeta, GenerationStatus } from '../generation';
import type { PaymentStatus } from '../billing';
import type { Paginated } from '../pagination';
import type { HealthStatus } from '../providers';

export type DashboardRange =
    | 'today'
    | '7d'
    | '30d'
    | 'month'
    | 'year'
    | 'custom';

export type OutcomeCounts = {
    completed: number;
    incomplete: number;
    failed: number;
};

/** Row 1 (HLD A7): counts from stored data; money is integer cents. */
export type AdminStats = {
    total_users: number;
    /** Accounts created inside the range. */
    new_users: number;
    /** Not currently suspended (G-14). */
    active_users: number;
    suspended_users: number;
    generations: OutcomeCounts;
    /** From Paid purchases in range; no refund adjustment (G-38). */
    credits_sold: number;
    revenue_cents: number;
};

/** Row 3: one bucket per hour (single day) or per day, split by model. */
export type UsageSeries = {
    unit: 'hour' | 'day';
    models: { id: string; label: string }[];
    buckets: { start: string; models: Record<string, OutcomeCounts> }[];
};

export type RecentPayment = {
    id: number;
    user_label: string;
    package_name: string;
    amount_cents: number;
    currency: 'usd';
    status: PaymentStatus;
    created_at: string;
};

export type ModelHealthTile = {
    model_id: string;
    is_active_model: boolean;
    status: HealthStatus;
    last_observed_at: string | null;
    /** Null when there was no traffic in the last hour. */
    success_rate_last_hour: number | null;
    median_first_token_ms: number | null;
    active_requests: number;
    max_concurrency: number;
};

export type RecentAdminActivity = {
    id: number;
    admin_name: string;
    action: string;
    target_label: string;
    created_at: string;
};

/** The only prop reloaded every 15 s (HLD A7 "Polling"). */
export type AdminOps = {
    health: ModelHealthTile[];
    active_generations: number;
    queue_length: number;
    activities: RecentAdminActivity[];
    messages: Pick<
        ContactMessage,
        'id' | 'name' | 'subject' | 'status' | 'created_at'
    >[];
    new_messages: number;
};

/** Props for `admin/Dashboard`. */
export type AdminDashboardPageProps = {
    filters: { range: DashboardRange; from: string; to: string };
    stats: AdminStats;
    usage: UsageSeries;
    payments: RecentPayment[];
    ops: AdminOps;
};

/** Props for `admin/Messages`. */
export type AdminMessagesPageProps = {
    messages: Paginated<ContactMessage>;
    filters: { status: ContactMessageStatus | null; q: string | null };
    counts: { all: number; new: number };
    /** From `?message={id}` (a link in the Dashboard widget). */
    openMessage: ContactMessage | null;
};

export type AdminUsersPageProps = {
    filters: { q: string | null; status: AccountStatus | null };
    users: Paginated<AdminUserRow>;
    /** All non-deleted accounts, whatever the filters. */
    total: number;
};

export type UserDetailTab =
    | 'overview'
    | 'content'
    | 'credits'
    | 'activity'
    | 'actions';

export type AdminUserDetail = AdminUserRow & {
    email_verified: boolean;
    /** Balance minus reserved is `available_credits`. */
    balance: number;
    reserved: number;
    purchased_credits: number;
    paid_payments: number;
    failed_payments: number;
    incomplete_count: number;
    failed_count: number;
    /** A count only: admins never see users' custom tones. */
    custom_tones_count: number;
    signup_bonus_at: string | null;
    last_login: { at: string; ip: string } | null;
    theme: 'light' | 'dark' | 'system';
    has_active_generation: boolean;
    suspensions: Suspension[];
};

/** Content History tab: metadata only, never prompt or text (G-9). */
export type AdminUserGeneration = AdminGenerationMeta & {
    custom_tone: boolean;
    template_deleted: boolean;
};

/** Generation rows read "Generation #id", never the user's prompt. */
export type AdminUserTransaction = {
    key: string;
    created_at: string;
    type: LedgerType;
    reference: string;
    credits: number;
    balance_after: number | null;
    payment: { status: PaymentStatus; amount_cents: number } | null;
};

export type AccountEventType =
    | 'login'
    | 'failed'
    | 'logout'
    | 'suspended'
    | 'suspension_ended';

export type AccountEvent = {
    key: string;
    created_at: string;
    event: AccountEventType;
    method: SignInMethod | null;
    ip: string | null;
    /** Device for sign-in events, otherwise a short note. */
    detail: string;
};

export type AdminUserDetailPageProps = {
    user: AdminUserDetail;
    filters: {
        tab: UserDetailTab;
        /** Content History status filter. */
        status: GenerationStatus | null;
        /** Credit Transactions type filter. */
        type: LedgerType | null;
        from: string | null;
        to: string | null;
    };
    generations: Paginated<AdminUserGeneration>;
    transactions: Paginated<AdminUserTransaction>;
    activity: AccountEvent[];
    actions: ActivityLog[];
};

export type CategoryRow = TemplateCategory & { templates_count: number };

export type AdminTemplatesPageProps = {
    tab: 'templates' | 'categories';
    templates: AdminTemplate[];
    categories: CategoryRow[];
    limits: { descriptionMax: number; promptMax: number };
};

export type AdminTonesPageProps = {
    tones: AdminSystemTone[];
    limits: { styleMax: number };
};

export type AdminPackagesPageProps = {
    /** Soft-deleted packages are not listed. */
    packages: AdminCreditPackage[];
};
