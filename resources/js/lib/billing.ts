import type {
    CheckoutReturn,
    LedgerType,
    PaymentStatus,
    TransactionTypeFilter,
    User,
} from '@/types';

/**
 * Credit & Billing helpers (HLD U5, U5a, B3.2, B3.3, G-35).
 */

/** "Still waiting for Stripe" after this long on the success return [Starting value]. */
export const CHECKOUT_SLOW_AFTER_MS = 3 * 60 * 1000;

/** Status checks while a returned payment is Pending [Starting value]. */
export const CHECKOUT_POLL_MS = 3000;

export const TRANSACTION_TYPE_FILTERS: {
    value: TransactionTypeFilter | null;
    label: string;
}[] = [
    { value: null, label: 'All' },
    { value: 'purchase', label: 'Purchase' },
    { value: 'generation', label: 'Generation' },
    { value: 'signup_bonus', label: 'Signup Bonus' },
    { value: 'admin_adjustment', label: 'Admin Adjustment' },
];

/** Type badge text and tone (design p1). */
export const LEDGER_TYPE_BADGES: Record<
    LedgerType,
    { label: string; tone: 'primary' | 'muted' | 'success' | 'info' }
> = {
    purchase: { label: 'Purchase', tone: 'primary' },
    generation: { label: 'Generation', tone: 'muted' },
    generation_cancelled: { label: 'Generation', tone: 'muted' },
    signup_bonus: { label: 'Signup Bonus', tone: 'success' },
    admin_adjustment: { label: 'Admin Adjustment', tone: 'info' },
    account_deletion_forfeit: { label: 'Account deleted', tone: 'muted' },
};

export const PAYMENT_STATUS_LABELS: Record<PaymentStatus, string> = {
    pending: 'Pending',
    paid: 'Paid',
    failed: 'Failed',
};

/** "+50", "−1", "0" (a real minus sign, design p1). */
export function signedCredits(credits: number): string {
    if (credits > 0) {
        return `+${credits}`;
    }

    return credits < 0 ? `−${Math.abs(credits)}` : '0';
}

/**
 * Why buying is blocked, or null (HLD B3.2 checks, G-35): maintenance blocks
 * every account including admins; an unverified email blocks purchases.
 */
export function purchaseBlockReason(input: {
    user: Pick<User, 'email_verified_at'> | null | undefined;
    maintenance: boolean;
}): string | null {
    if (input.maintenance) {
        return 'Purchases are paused during maintenance.';
    }

    if (!input.user) {
        return 'Sign in to buy credits.';
    }

    if (input.user.email_verified_at === null) {
        return 'Verify your email to buy credits.';
    }

    return null;
}

/** The return banner to show (design p2–p5), or null. */
export type CheckoutBanner =
    | { kind: 'confirming'; title: string; message: string }
    | { kind: 'slow'; title: string; message: string }
    | { kind: 'confirmed'; title: string; message: string }
    | { kind: 'failed'; title: string; message: string }
    | { kind: 'cancelled'; title: string; message: string };

export function checkoutBanner(
    checkout: CheckoutReturn | null,
    now: number | null,
    email: string | null,
): CheckoutBanner | null {
    if (checkout === null) {
        return null;
    }

    if (checkout.status === 'cancelled') {
        return {
            kind: 'cancelled',
            title: 'Checkout cancelled',
            message:
                "You weren't charged. The open checkout expires automatically within 30 minutes and is then marked Failed.",
        };
    }

    const purchase = `${checkout.package_name} · ${checkout.credits} credits`;

    if (checkout.status === 'paid') {
        return {
            kind: 'confirmed',
            title: `Payment confirmed — ${checkout.credits} credits added`,
            message: email
                ? `A receipt has been sent to ${email}.`
                : 'A receipt has been sent to your email.',
        };
    }

    if (checkout.status === 'failed') {
        return {
            kind: 'failed',
            title: 'Payment not completed',
            message: `${purchase}: Stripe didn't confirm this payment, so no credits were added. You can start a new purchase.`,
        };
    }

    const waited =
        now === null ? 0 : now - new Date(checkout.created_at).getTime();

    if (waited >= CHECKOUT_SLOW_AFTER_MS) {
        return {
            kind: 'slow',
            title: 'Still waiting for Stripe',
            message:
                'This is taking longer than usual. Your payment is recorded as Pending and credits appear as soon as Stripe confirms it — no need to pay again.',
        };
    }

    return {
        kind: 'confirming',
        title: 'Confirming payment…',
        message: `${purchase} · ${formatCents(checkout.amount_cents)}. Credits are added as soon as Stripe confirms your payment. You can leave this page.`,
    };
}

function formatCents(cents: number): string {
    return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
    }).format(cents / 100);
}

/**
 * A transaction date (design p1): "23 Nov, 01:20", with the year when it is
 * not the current one. Without `now` (before mount) the UTC date is used.
 */
export function transactionDate(iso: string, now: Date | null): string {
    const date = new Date(iso);
    const timeZone = now === null ? 'UTC' : undefined;
    const sameYear = now !== null && date.getFullYear() === now.getFullYear();
    const day = new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: sameYear ? undefined : 'numeric',
        timeZone,
    }).format(date);
    const time = new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone,
    }).format(date);

    return `${day}, ${time}`;
}
