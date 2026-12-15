import { detailDate } from '@/lib/contentHistory';
import type {
    AccountStatus,
    ActivityLog,
    AdminUserRow,
    SignInMethod,
    UserDetailTab,
} from '@/types';

/** Admin Users and User Detail helpers (HLD A7, B5.3–B5.4). */

export const USER_STATUS_TABS: {
    value: AccountStatus | null;
    label: string;
}[] = [
    { value: null, label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'suspended', label: 'Suspended' },
    { value: 'unverified', label: 'Unverified' },
];

export const USER_DETAIL_TABS: { value: UserDetailTab; label: string }[] = [
    { value: 'overview', label: 'Overview' },
    { value: 'content', label: 'Content History' },
    { value: 'credits', label: 'Credit Transactions' },
    { value: 'activity', label: 'Account Activity' },
    { value: 'actions', label: 'Admin Actions' },
];

export type SuspensionDuration = '1' | '7' | '30' | 'custom' | 'permanent';

export const SUSPENSION_DURATIONS: {
    value: SuspensionDuration;
    label: string;
}[] = [
    { value: '1', label: '1 day' },
    { value: '7', label: '7 days' },
    { value: '30', label: '30 days' },
    { value: 'custom', label: 'Custom date' },
    { value: 'permanent', label: 'Permanent' },
];

/** When a suspension ends; null for permanent or an unfinished custom date. */
export function suspensionEnd(
    duration: SuspensionDuration,
    custom: string,
    now: Date,
): Date | null {
    if (duration === 'permanent') {
        return null;
    }

    if (duration === 'custom') {
        const date = new Date(custom);

        return custom === '' || Number.isNaN(date.getTime()) ? null : date;
    }

    return new Date(now.getTime() + Number(duration) * 86_400_000);
}

export function suspendButtonLabel(duration: SuspensionDuration): string {
    if (duration === 'permanent') {
        return 'Suspend permanently';
    }

    if (duration === 'custom') {
        return 'Suspend until date';
    }

    return `Suspend for ${duration === '1' ? '1 day' : `${duration} days`}`;
}

/** "Suspended · until 30 Nov" or "Suspended · permanent". */
export function userStatusLabel(
    user: Pick<AdminUserRow, 'status' | 'suspended_until'>,
    local: boolean,
): string | undefined {
    if (user.status !== 'suspended') {
        return undefined;
    }

    if (user.suspended_until === null) {
        return 'Suspended · permanent';
    }

    const day = new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        timeZone: local ? undefined : 'UTC',
    }).format(new Date(user.suspended_until));

    return `Suspended · until ${day}`;
}

export function signInLabel(
    methods: SignInMethod[],
    twoFactor: boolean,
): string {
    const names = methods
        .map((method) => (method === 'google' ? 'Google' : 'Password'))
        .join(', ');

    return twoFactor ? `${names} · 2FA` : names;
}

/** The superadmin (D-039); mocks still say `admin`. */
export function isAdminRole(role: AdminUserRow['role']): boolean {
    return role === 'superadmin' || role === 'admin';
}

/** Admin accounts get no Suspend or Delete (G-23, D-039). */
export function canSuspendOrDelete(user: Pick<AdminUserRow, 'role'>): boolean {
    return !isAdminRole(user.role);
}

export type Adjustment = 'add' | 'deduct';

export type AdjustmentPreview = {
    /** Signed amount, or null while the input isn't a positive whole number. */
    amount: number | null;
    after: number | null;
    error: string | null;
};

/** A deduction can't take available credits below zero (B5.3). */
export function adjustmentPreview(
    direction: Adjustment,
    input: string,
    available: number,
): AdjustmentPreview {
    const text = input.trim();

    if (text === '') {
        return { amount: null, after: null, error: null };
    }

    if (!/^\d+$/.test(text) || Number(text) === 0) {
        return {
            amount: null,
            after: null,
            error: 'Enter a whole number above zero.',
        };
    }

    const amount = direction === 'add' ? Number(text) : -Number(text);
    const after = available + amount;

    return {
        amount,
        after,
        error:
            after < 0
                ? `Can't deduct more than the ${available} available credits.`
                : null,
    };
}

export function generationNumber(id: string): string {
    return `#${id.slice(-6)}`;
}

/** "active → suspended until 30 Nov" or "263 → 268 (+5)" (Admin Actions tab). */
export function describeChange(
    log: Pick<ActivityLog, 'before' | 'after'>,
    local: boolean,
): string {
    const before = log.before ?? {};
    const after = log.after ?? {};

    if (typeof after.balance === 'number') {
        const amount = Number(after.amount ?? 0);

        return `${String(before.balance)} → ${after.balance} (${amount > 0 ? '+' : '−'}${Math.abs(amount)})`;
    }

    if (typeof after.status === 'string') {
        const until =
            typeof after.until === 'string'
                ? ` until ${detailDate(after.until, local).split(',')[0]}`
                : '';

        return `${String(before.status)} → ${after.status}${until}`;
    }

    return '—';
}

export function changeReason(log: Pick<ActivityLog, 'after'>): string {
    return typeof log.after?.reason === 'string' ? log.after.reason : '—';
}

export type UserDialogAction = 'suspend' | 'unsuspend' | 'credits' | 'delete';

export type UserChange =
    | { action: 'suspend'; until: string | null }
    | { action: 'unsuspend' }
    | { action: 'credits'; amount: number }
    | { action: 'delete' };

/**
 * The row after an accepted change, or null once deleted. The preview shows it
 * locally; in Stage D the server's reload carries the real values.
 */
export function applyUserChange<T extends AdminUserRow>(
    user: T,
    change: UserChange,
): T | null {
    switch (change.action) {
        case 'suspend':
            return {
                ...user,
                status: 'suspended',
                suspended_until: change.until,
            };
        case 'unsuspend':
            return { ...user, status: 'active', suspended_until: null };
        case 'credits':
            return {
                ...user,
                available_credits: user.available_credits + change.amount,
            };
        case 'delete':
            return null;
    }
}
