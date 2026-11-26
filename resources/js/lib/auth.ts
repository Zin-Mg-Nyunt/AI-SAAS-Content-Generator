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
