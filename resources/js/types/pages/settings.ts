import type { Appearance } from '../ui';

/** Settings tabs (HLD U6). `two-factor` is shown to admins only. */
export type SettingsTab =
    | 'profile'
    | 'email'
    | 'password'
    | 'appearance'
    | 'two-factor'
    | 'delete-account';

/** A requested email change waiting for the link sent to the new address (HLD B1.3). */
export type PendingEmailChange = {
    email: string;
    /** The link expires 60 minutes after it was sent (starting value). */
    expires_at: string;
};

/** Admin 2FA status for the Two-Factor tab (HLD U6, G-22). */
export type TwoFactorStatus = {
    recoveryCodesLeft: number;
    recoveryCodesTotal: number;
};

/** What the Delete Account tab needs (HLD B1.4, F-Q3). */
export type AccountDeletionInfo = {
    /** Remaining balance; all of it is forfeited on deletion. */
    credits: number;
    /** The last active admin can't delete their account. */
    isLastActiveAdmin: boolean;
};

/** Props for `user/Settings` (HLD U6). Field errors come in the `errors` prop. */
export type SettingsPageProps = {
    tab: SettingsTab;
    /** Email of the linked Google account, shown under sign-in methods. */
    googleEmail: string | null;
    pendingEmailChange: PendingEmailChange | null;
    /** Saved theme (`users.theme`), applied before the page paints. */
    theme: Appearance;
    /** Admins only; null for ordinary users. */
    twoFactor: TwoFactorStatus | null;
    account: AccountDeletionInfo;
};

/**
 * Props for `auth/ConfirmEmailChange` (HLD B1.3, D-044): the page the emailed link opens. It changes
 * nothing; the change is made by the POST behind its Confirm button, sent to the page's own URL.
 * The token stays in that URL and is never a prop.
 */
export type ConfirmEmailChangePageProps = {
    valid: boolean;
    /** Set when `valid`. */
    newEmail?: string;
    /** Set when `valid`; the link expires 60 minutes after it was sent. */
    expiresAt?: string;
    /** Set when not `valid`: unknown, expired, used, or unavailable. */
    message?: string;
};
