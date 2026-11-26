import { isValidEmail } from '@/lib/validation';
import type { AuthMode } from '@/types';

/** Heading and subtitle for each /auth mode (Authentication design). */
export function authHeading(
    mode: AuthMode,
    options: { signupBonus: number; email: string | null },
): { title: string; subtitle: string } {
    switch (mode) {
        case 'register':
            return {
                title: 'Create your account',
                subtitle: `Get ${options.signupBonus} free credits after you verify your email.`,
            };
        case 'forgot':
            return {
                title: 'Reset your password',
                subtitle:
                    "Enter your account email and we'll send a reset link. Signed in with Google only? Use this to set your first password.",
            };
        case 'reset':
            return {
                title: 'Choose a new password',
                subtitle: `For ${options.email ?? 'your account'}. You'll be signed out of all other devices.`,
            };
        case 'verification-expired':
            return { title: 'Link expired', subtitle: '' };
        case 'google-link':
            return { title: 'Connect your Google account', subtitle: '' };
        case 'two-factor-setup':
            return {
                title: 'Set up two-factor authentication',
                subtitle:
                    'Required for every admin. Scan with an authenticator app, then enter the 6-digit code.',
            };
        case 'two-factor':
            return {
                title: 'Two-factor authentication',
                subtitle: 'Enter the 6-digit code from your authenticator app.',
            };
        default:
            return {
                title: 'Welcome back',
                subtitle: 'Log in to continue writing.',
            };
    }
}

/**
 * URL for another mode of the same page: keeps the path and other query values
 * (e.g. `intended`), drops the preview `state`.
 */
export function authModeUrl(currentUrl: string, mode: AuthMode): string {
    const url = new URL(currentUrl, 'http://localhost');

    url.searchParams.set('mode', mode);
    url.searchParams.delete('state');

    return `${url.pathname}${url.search}`;
}

/** HLD A5: minimum password length (the server also rejects breached passwords). */
export const PASSWORD_MIN_LENGTH = 8;

export type LoginFields = { email: string; password: string };

export type RegisterFields = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    terms: boolean;
};

export type FieldErrors<T> = Partial<Record<keyof T, string>>;

function emailError(email: string): string | undefined {
    if (email.trim() === '') {
        return 'Email is required.';
    }

    return isValidEmail(email.trim())
        ? undefined
        : 'Enter a valid email address.';
}

/** Instant checks for the login form. */
export function validateLogin(fields: LoginFields): FieldErrors<LoginFields> {
    const errors: FieldErrors<LoginFields> = {};
    const email = emailError(fields.email);

    if (email) {
        errors.email = email;
    }

    if (fields.password === '') {
        errors.password = 'Password is required.';
    }

    return errors;
}

/** Instant checks for the register form (HLD A5 password rules, terms checkbox). */
export function validateRegister(
    fields: RegisterFields,
): FieldErrors<RegisterFields> {
    const errors: FieldErrors<RegisterFields> = {};
    const name = fields.name.trim();
    const email = emailError(fields.email);

    if (name === '') {
        errors.name = 'Name is required.';
    } else if (name.length > 255) {
        errors.name = 'Name must be at most 255 characters.';
    }

    if (email) {
        errors.email = email;
    }

    if (fields.password === '') {
        errors.password = 'Password is required.';
    } else if (fields.password.length < PASSWORD_MIN_LENGTH) {
        errors.password = `Use at least ${PASSWORD_MIN_LENGTH} characters.`;
    }

    if (fields.password_confirmation !== fields.password) {
        errors.password_confirmation = "Passwords don't match.";
    }

    if (!fields.terms) {
        errors.terms =
            'Accept the Terms of Service and Privacy Policy to continue.';
    }

    return errors;
}
