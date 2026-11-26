import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Email verification actions (HLD B1.1, D-014). Components call
 * `useVerificationActions()` and never know where the implementation comes from.
 *
 * Stage D: replace the default with Fortify's resend route (POST
 * /email/verification-notification via Inertia) and remove the register hook.
 */
export type VerificationActions = {
    /**
     * Sends a new verification link: to the signed-in user, or to `email` when
     * following an expired link while logged out (P2e, D-019). Rate limited.
     */
    resend(email?: string | null): Promise<ActionResult>;
};

let implementation: VerificationActions = {
    resend: async () => notConnected,
};

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerVerificationActions(
    actions: VerificationActions,
): void {
    implementation = actions;
}

export function useVerificationActions(): VerificationActions {
    return {
        resend: (email) => implementation.resend(email),
    };
}
