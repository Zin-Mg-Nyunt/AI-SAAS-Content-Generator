/**
 * Billing contracts (HLD C2: wallets, credit_transactions, credit_packages, payments; C3 unified history).
 * Money is integer cents with an explicit currency; never floats.
 */

export type LedgerType =
    | 'signup_bonus'
    | 'generation'
    /** A cancel the user confirmed after output had started: charged, no content (D-028). */
    | 'generation_cancelled'
    | 'purchase'
    | 'admin_adjustment'
    | 'account_deletion_forfeit';

export type PaymentStatus = 'pending' | 'paid' | 'failed';

/** Balance as the server computes it; available = balance - reserved. */
export type CreditBalance = {
    balance: number;
    reserved: number;
    available: number;
};

export type CreditPackage = {
    id: number;
    name: string;
    credits: number;
    price_cents: number;
    currency: 'usd';
    is_highlighted: boolean;
};

/** Admin view (Credit Package Management). */
export type AdminCreditPackage = CreditPackage & {
    is_active: boolean;
    sort_order: number;
    payments_count: number;
    deleted_at: string | null;
};

/**
 * One row of the user's unified transaction history (HLD A6 U5, C3):
 * ledger rows plus payments that have no ledger row yet (pending/failed).
 */
export type UserTransactionRow = {
    /** Stable row key, e.g. "ledger:12" or "payment:7". */
    key: string;
    created_at: string;
    type: LedgerType;
    description: string;
    /** Signed credit change; 0 for pending/failed purchases. */
    credits: number;
    balance_after: number | null;
    amount_cents: number | null;
    currency: 'usd' | null;
    payment_status: PaymentStatus | null;
    /** Generation rows link to their content, or show "Content deleted". */
    content_id: string | null;
    content_deleted: boolean;
};

/** Admin Transactions → Credit Ledger tab. */
export type AdminLedgerEntry = {
    id: number;
    user_id: number;
    user_label: string;
    type: LedgerType;
    amount: number;
    balance_before: number;
    balance_after: number;
    reference_type: 'generation' | 'payment' | null;
    reference_id: string | null;
    admin_name: string | null;
    reason: string | null;
    created_at: string;
};

/** Admin Transactions → Payments tab. */
export type AdminPayment = {
    id: number;
    user_id: number;
    user_label: string;
    package_name: string;
    credits: number;
    amount_cents: number;
    currency: 'usd';
    status: PaymentStatus;
    stripe_session_id: string;
    stripe_payment_intent_id: string | null;
    livemode: boolean;
    credit_outcome: 'granted' | 'not_granted_account_deleted' | null;
    /** Pending, but Stripe reports it paid: the webhook is missing (B3.4). */
    stripe_paid_detected_at: string | null;
    paid_at: string | null;
    created_at: string;
};
