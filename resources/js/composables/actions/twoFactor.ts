import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Admin two-factor actions (HLD A5, G-22, D-014). No admin page is reachable until
 * the second factor is verified in the session.
 *
 * Stage D: Fortify routes. confirmSetup → `POST /user/confirmed-two-factor-authentication`
 * then `GET /user/two-factor-recovery-codes`; challenge → `POST /two-factor-challenge`
 * (`code` or `recovery_code`, rate limited); finishSetup → continue to `/admin`;
 * logout → `POST /logout`. Remove the register hook.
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
    challenge: async () => notConnected,
    finishSetup: async () => notConnected,
    logout: async () => notConnected,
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
