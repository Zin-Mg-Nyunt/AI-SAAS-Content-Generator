import { router } from '@inertiajs/vue3';
import { confirm as confirmSetupRoute } from '@/actions/App/Http/Controllers/Settings/TwoFactorController';
import { fieldErrorsOf, isOk, messageOf, sendJson } from '@/lib/http';
import { postAction } from '@/lib/inertiaAction';
import { logout as logoutRoute } from '@/routes';
import { store as twoFactorLogin } from '@/routes/two-factor/login';
import type { ActionResult } from './types';

/**
 * Superadmin two-factor actions (HLD A5, D-040, D-014). 2FA is optional.
 *
 * challenge → `POST /two-factor-challenge` (`code` or `recovery_code`, 5 per
 * minute); logout → `POST /logout`, which also drops a half-finished login.
 * Setup (opened from Settings → Two-Factor → Turn on): confirmSetup →
 * `POST /settings/two-factor/confirm`, which turns 2FA on, keeps this session signed
 * in and returns the recovery codes once; finishSetup and cancelSetup go back to
 * Settings (a cancelled setup changes nothing).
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
    cancelSetup(): Promise<ActionResult>;
    logout(): Promise<ActionResult>;
};

const SETTINGS_TWO_FACTOR = '/settings?tab=two-factor';

let implementation: TwoFactorActions = {
    async confirmSetup(code) {
        const answer = await sendJson('post', confirmSetupRoute.url(), {
            code,
        });

        if (isOk(answer)) {
            return {
                ok: true,
                message: messageOf(answer, ''),
                recoveryCodes: answer.data?.recoveryCodes as string[],
            };
        }

        return {
            ok: false,
            message: messageOf(answer, "That code didn't work. Try again."),
            errors: answer ? fieldErrorsOf(answer) : undefined,
        };
    },
    challenge: (answer) =>
        postAction(twoFactorLogin.url(), answer, {
            success: '',
            failure: "That code didn't work. Please try again.",
            tooMany: 'Too many attempts. Please wait a minute and try again.',
        }),
    async finishSetup() {
        router.visit(SETTINGS_TWO_FACTOR);

        return { ok: true, message: 'Two-factor authentication is on.' };
    },
    async cancelSetup() {
        router.visit(SETTINGS_TWO_FACTOR);

        return { ok: true, message: '' };
    },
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
        cancelSetup: () => implementation.cancelSetup(),
        logout: () => implementation.logout(),
    };
}
