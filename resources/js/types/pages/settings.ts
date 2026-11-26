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

/** Props for `user/Settings` (HLD U6). Field errors come in the `errors` prop. */
export type SettingsPageProps = {
    tab: SettingsTab;
    /** Email of the linked Google account, shown under sign-in methods. */
    googleEmail: string | null;
    pendingEmailChange: PendingEmailChange | null;
    /** Saved theme (`users.theme`), applied before the page paints. */
    theme: Appearance;
};
