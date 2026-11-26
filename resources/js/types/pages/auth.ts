import type { PublicSiteSettings } from '../settings';

/** Modes of the single /auth page (HLD A3 P2–P2e, A5, D-019). */
export type AuthMode =
    | 'login'
    | 'register'
    | 'forgot'
    | 'reset'
    | 'verification-expired'
    | 'google-link'
    | 'two-factor-setup'
    | 'two-factor';

/** A message shown above the login form that is not a field error (HLD B1.1). */
export type AuthNotice = {
    kind: 'suspended';
    /** e.g. "Account suspended until 30 Nov 2026" or "Account suspended". */
    title: string;
};

/** Props for `public/Auth`: served by the auth controller in Stage D. */
export type AuthPageProps = {
    mode: AuthMode;
    settings: Pick<
        PublicSiteSettings,
        | 'site_name'
        | 'registration_enabled'
        | 'maintenance'
        | 'signup_bonus'
        | 'support_email'
    >;
    /** Prefilled or known email: reset link, Google link, expired verification. */
    email: string | null;
    /** Password reset token from the emailed link (mode=reset). */
    resetToken: string | null;
    /** The reset link is invalid or has expired (mode=reset). */
    resetLinkExpired: boolean;
    /** Page to open after signing in (?intended=), validated by the server. */
    intended: string | null;
    notice: AuthNotice | null;
    /** Admin 2FA enrolment data (mode=two-factor-setup); never stored in the browser. */
    twoFactor: { qrSvg: string; secret: string } | null;
};
