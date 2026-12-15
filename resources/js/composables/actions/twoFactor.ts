import type { ActionResult } from './types';
import { postAction } from '@/lib/inertiaAction';
import { logout as logoutRoute } from '@/routes';
import { store as twoFactorLogin } from '@/routes/two-factor/login';
import { notConnected } from './types';

/**
 * Admin two-factor actions (HLD A5, G-22, D-014). No admin page is reachable until
 * the second factor is verified in the session.
 *
 * challenge → `POST /two-factor-challenge` (`code` or `recovery_code`, 5 per
 * minute); logout → `POST /logout`, which also drops a half-finished login.
 * Admin phases: confirmSetup → `POST /user/confirmed-two-factor-authentication`
 * then `GET /user/two-factor-recovery-codes`; finishSetup → continue to `/admin`.
 */
export type TwoFactorConfirmResult = ActionResult & {
    /** Shown once, on the next step only; never stored in the browser. */
    recoveryCodes?: string[];
};

export type TwoFactorActions = {
    confirmSetup(code: string): Promise<TwoFactorConfirmResult>;
    challenge(
        answer: { code: string } | { recovery_code: string },
    ): Promise<ActionResult>;
    finishSetup(): Promise<ActionResult>;
    logout(): Promise<ActionResult>;
};

let implementation: TwoFactorActions = {
    confirmSetup: async () => notConnected,
    challenge: (answer) =>
        postAction(twoFactorLogin.url(), answer, {
            success: '',
            failure: "That code didn't work. Please try again.",
            tooMany: 'Too many attempts. Please wait a minute and try again.',
        }),
    finishSetup: async () => notConnected,
    logout: () =>
        postAction(
            logoutRoute.url(),
            {},
            {
                success: 'Logged out.',
                failure: "We couldn't log you out. Please try again.",
            },
        ),
};

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerTwoFactorActions(actions: TwoFactorActions): void {
    implementation = actions;
}

export function useTwoFactorActions(): TwoFactorActions {
    return {
        confirmSetup: (code) => implementation.confirmSetup(code),
        challenge: (answer) => implementation.challenge(answer),
        finishSetup: () => implementation.finishSetup(),
        logout: () => implementation.logout(),
    };
}
