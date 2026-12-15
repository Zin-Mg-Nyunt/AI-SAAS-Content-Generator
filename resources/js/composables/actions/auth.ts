import { redirect as googleRedirect } from '@/routes/auth/google';
import { store as loginStore } from '@/routes/login';
import {
    email as passwordEmail,
    update as passwordUpdate,
} from '@/routes/password';
import { store as registerStore } from '@/routes/register';
import { postAction } from '@/lib/inertiaAction';
import type { ActionResult } from './types';

/**
 * Sign-in and sign-up actions (HLD A5, B1.1–B1.2, D-014).
 *
 * Inertia posts to Fortify's routes: the server redirects to the intended page or
 * the dashboard (admins with 2FA: the 2FA step), so success needs no toast. The
 * intended page was stored when /auth opened. Google is a full-page redirect.
 */
export type LoginSubmission = {
    email: string;
    password: string;
    remember: boolean;
    intended: string | null;
};

export type RegisterSubmission = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    terms: boolean;
    intended: string | null;
};

export type ResetPasswordSubmission = {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
};

export type AuthActions = {
    login(submission: LoginSubmission): Promise<ActionResult>;
    register(submission: RegisterSubmission): Promise<ActionResult>;
    continueWithGoogle(intended: string | null): Promise<ActionResult>;
    /** Always answers the same way, whether or not the account exists (HLD A5). */
    forgotPassword(email: string): Promise<ActionResult>;
    resetPassword(submission: ResetPasswordSubmission): Promise<ActionResult>;
    /** Proves ownership with the password, then links the Google account (HLD B1.2). */
    linkGoogle(email: string, password: string): Promise<ActionResult>;
};

const serverActions: AuthActions = {
    login: ({ email, password, remember }) =>
        postAction(
            loginStore.url(),
            { email, password, remember },
            {
                success: '',
                failure: "We couldn't log you in. Please try again.",
            },
        ),
    register: ({ name, email, password, password_confirmation, terms }) =>
        postAction(
            registerStore.url(),
            { name, email, password, password_confirmation, terms },
            {
                success: '',
                failure: 'Please check the highlighted fields.',
                tooMany:
                    'Too many sign-ups from this network. Please try again later.',
            },
        ),
    async continueWithGoogle() {
        window.location.assign(googleRedirect.url());

        return { ok: true, message: '' };
    },
    forgotPassword: (email) =>
        postAction(
            passwordEmail.url(),
            { email },
            {
                success: "If an account exists, we've sent a link.",
                failure: "We couldn't send the link. Please try again.",
                tooMany:
                    'Too many reset requests for this email. Please try again later.',
            },
            { preserveState: true },
        ),
    resetPassword: (submission) =>
        postAction(passwordUpdate.url(), submission, {
            success: 'Password updated. Log in with your new password.',
            failure: "We couldn't update your password. Please try again.",
        }),
    async linkGoogle(email, password) {
        const result = await postAction(
            loginStore.url(),
            { email, password, remember: false },
            {
                success: 'Google sign-in is now linked to your account.',
                failure:
                    "We couldn't link your Google account. Please try again.",
            },
        );

        // Fortify reports a wrong password on `email`; the link form has only a password field.
        return result.ok || !result.errors?.email
            ? result
            : { ...result, errors: { password: result.errors.email } };
    },
};

let implementation: AuthActions = serverActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerAuthActions(actions: AuthActions): void {
    implementation = actions;
}

export function useAuthActions(): AuthActions {
    return {
        login: (submission) => implementation.login(submission),
        register: (submission) => implementation.register(submission),
        continueWithGoogle: (intended) =>
            implementation.continueWithGoogle(intended),
        forgotPassword: (email) => implementation.forgotPassword(email),
        resetPassword: (submission) => implementation.resetPassword(submission),
        linkGoogle: (email, password) =>
            implementation.linkGoogle(email, password),
    };
}
