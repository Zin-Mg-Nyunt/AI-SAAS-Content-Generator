import type {
    CreditBalance,
    CreditPackage,
    PaymentStatus,
    UserTransactionRow,
} from '../billing';
import type { Paginated } from '../pagination';

/** Transaction history filter (HLD U5); "generation" includes confirmed-cancel charges. */
export type TransactionTypeFilter =
    | 'purchase'
    | 'generation'
    | 'signup_bonus'
    | 'admin_adjustment';

export type TransactionFilters = {
    type: TransactionTypeFilter | null;
    /** Inclusive dates, YYYY-MM-DD (same presets as Content History, D-030). */
    from: string | null;
    to: string | null;
};

/**
 * The payment return (HLD U5a, `?checkout=success|cancel`): the server reads
 * the payment's status; the page never adds credits itself (B3.2).
 */
export type CheckoutReturn =
    | { status: 'cancelled' }
    | {
          status: PaymentStatus;
          package_name: string;
          credits: number;
          amount_cents: number;
          currency: 'usd';
          /** When the payment was created, for the "Still waiting for Stripe" limit. */
          created_at: string;
      };

/** Props for `user/Billing` (HLD U5): BillingController@index in Stage D. */
export type BillingPageProps = {
    balance: CreditBalance;
    /** Credits granted from Paid purchases; refunds never subtract (G-38). */
    totalPurchased: number;
    packages: CreditPackage[];
    /** From `?package=` (a Landing Pricing link) when that package is active. */
    selectedPackageId: number | null;
    transactions: Paginated<UserTransactionRow>;
    filters: TransactionFilters;
    checkout: CheckoutReturn | null;
};
