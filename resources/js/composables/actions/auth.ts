import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Sign-in and sign-up actions (HLD A5, B1.1–B1.2, D-014).
 *
 * Stage D: login and register become Inertia posts to Fortify (`POST /login` with
 * `remember`, `POST /register`); the server redirects to `intended` or the
 * dashboard (admins: the 2FA step). Google becomes a full-page redirect to
 * `/auth/google/redirect`. Remove the register hook.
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

export type AuthActions = {
    login(submission: LoginSubmission): Promise<ActionResult>;
    register(submission: RegisterSubmission): Promise<ActionResult>;
    continueWithGoogle(intended: string | null): Promise<ActionResult>;
};

const notConnectedActions: AuthActions = {
    login: async () => notConnected,
    register: async () => notConnected,
    continueWithGoogle: async () => notConnected,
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
    };
}
