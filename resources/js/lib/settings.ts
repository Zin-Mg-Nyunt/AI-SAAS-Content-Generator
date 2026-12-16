import type { FieldErrors, NewPasswordFields } from '@/lib/auth';
import { validateEmailField, validateNewPassword } from '@/lib/auth';
import type { SettingsTab } from '@/types';

export type SettingsTabInfo = {
    id: SettingsTab;
    label: string;
    adminOnly?: boolean;
    userOnly?: boolean;
    danger?: boolean;
};

/**
 * HLD U6 tab order. Two-Factor is for the superadmin only (D-040); a superadmin
 * has no Delete Account (D-039).
 */
export const SETTINGS_TABS: SettingsTabInfo[] = [
    { id: 'profile', label: 'Profile' },
    { id: 'email', label: 'Email' },
    { id: 'password', label: 'Password' },
    { id: 'appearance', label: 'Appearance' },
    { id: 'two-factor', label: 'Two-Factor', adminOnly: true },
    {
        id: 'delete-account',
        label: 'Delete Account',
        danger: true,
        userOnly: true,
    },
];

export function visibleSettingsTabs(isAdmin: boolean): SettingsTabInfo[] {
    return SETTINGS_TABS.filter((tab) =>
        isAdmin ? !tab.userOnly : !tab.adminOnly,
    );
}

/** The same page with `?tab=` set (`/settings?tab=<name>`). Other query values are kept. */
export function settingsTabUrl(currentUrl: string, tab: SettingsTab): string {
    const url = new URL(currentUrl, 'http://localhost');

    url.searchParams.set('tab', tab);

    return `${url.pathname}${url.search}`;
}

export function validateName(name: string): { name?: string } {
    return name.trim() === '' ? { name: 'Enter your name.' } : {};
}

/** HLD B1.3: a valid address that differs from the current one (uniqueness is checked by the server). */
export function validateEmailChange(
    newEmail: string,
    currentEmail: string,
): { email?: string } {
    const errors = validateEmailField(newEmail);

    if (errors.email) {
        return errors;
    }

    return newEmail.trim().toLowerCase() === currentEmail.toLowerCase()
        ? { email: 'This is already your email address.' }
        : {};
}

export type PasswordChangeFields = NewPasswordFields & {
    current_password: string;
};

export function validatePasswordChange(
    fields: PasswordChangeFields,
): FieldErrors<PasswordChangeFields> {
    const errors: FieldErrors<PasswordChangeFields> =
        validateNewPassword(fields);

    if (fields.current_password === '') {
        errors.current_password = 'Enter your current password.';
    }

    return errors;
}

/** "12 Oct 2026", in UTC so the server render and the browser agree. */
export function memberSince(iso: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(iso));
}

/** The word typed to confirm deletion (HLD B1.4); must match exactly. */
export const DELETE_CONFIRMATION_WORD = 'DELETE';

export type DeleteAccountFields = {
    password: string;
    confirmation: string;
    code: string;
};

/**
 * Whether the delete dialog can be submitted (HLD B1.4): the exact word, the
 * current password for password users, and a 6-digit code for admins.
 * Google-only users confirm with Google instead of a password.
 */
export function canConfirmDeletion(
    fields: DeleteAccountFields,
    needs: { password: boolean; code: boolean },
): boolean {
    return (
        fields.confirmation === DELETE_CONFIRMATION_WORD &&
        (!needs.password || fields.password !== '') &&
        (!needs.code || /^\d{6}$/.test(fields.code))
    );
}

/** "37 credits" / "1 credit". */
export function creditsLabel(credits: number): string {
    return `${credits.toLocaleString('en-US')} ${credits === 1 ? 'credit' : 'credits'}`;
}
