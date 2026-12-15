import { isOk, messageOf, sendJson } from '@/lib/http';
import { send } from '@/routes/verification';
import type { ActionResult } from './types';

/**
 * Email verification actions (HLD B1.1, D-014). Components call
 * `useVerificationActions()` and never know where the implementation comes from.
 *
 * A JSON post to Fortify's resend route (`POST /email/verification-notification`),
 * which needs a signed-in user: an expired link is only opened after login
 * because the verification route itself needs one.
 */
export type VerificationActions = {
    /**
     * Sends a new verification link: to the signed-in user, or to `email` when
     * following an expired link while logged out (P2e, D-019). Rate limited.
     */
    resend(email?: string | null): Promise<ActionResult>;
};

const serverActions: VerificationActions = {
    async resend() {
        const answer = await sendJson('post', send.url());
        const status = answer?.status;

        if (status === 204) {
            return { ok: true, message: 'Your email is already verified.' };
        }

        if (isOk(answer)) {
            return {
                ok: true,
                message: "We've sent a new verification link to your email.",
            };
        }

        if (status === 401) {
            return {
                ok: false,
                message: 'Log in first, then ask for a new link.',
            };
        }

        if (status === 429) {
            return {
                ok: false,
                message: 'Please wait a minute before asking for another link.',
            };
        }

        return {
            ok: false,
            message: messageOf(
                answer,
                "We couldn't send the link. Please try again.",
            ),
        };
    },
};

let implementation: VerificationActions = serverActions;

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
