import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Sign-in and sign-up actions (HLD A5, B1.1–B1.2, D-014).
 *
 * Stage D: login and register become Inertia posts to Fortify (`POST /login` with
 * `remember`, `POST /register`); the server redirects to `intended` or the
 * dashboard (admins: the 2FA step). Google becomes a full-page redirect to
 * `/auth/google/redirect`. Forgot and reset post to Fortify's password routes
 * (`POST /forgot-password`, `POST /reset-password`); linking Google posts the
 * password to the Google-link endpoint (HLD B1.2). Remove the register hook.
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
    linkGoogle(password: string): Promise<ActionResult>;
};

const notConnectedActions: AuthActions = {
    login: async () => notConnected,
    register: async () => notConnected,
    continueWithGoogle: async () => notConnected,
    forgotPassword: async () => notConnected,
    resetPassword: async () => notConnected,
    linkGoogle: async () => notConnected,
};

let implementation: AuthActions = notConnectedActions;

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
        linkGoogle: (password) => implementation.linkGoogle(password),
    };
}
