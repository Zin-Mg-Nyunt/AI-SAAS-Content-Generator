import {
    adjustCredits as adjustCreditsRoute,
    destroy,
    suspend as suspendRoute,
    unsuspend as unsuspendRoute,
} from '@/actions/App/Http/Controllers/Admin/UserController';
import { fieldErrorsOf, isOk, messageOf, sendJson } from '@/lib/http';
import type { HttpAnswer } from '@/lib/http';
import type { ActionResult } from './types';

/**
 * Admin user management (HLD B5.3–B5.4; D-014). A reason is always required.
 *
 * `POST /admin/users/{id}/suspensions`, `DELETE /admin/users/{id}/suspensions`,
 * `DELETE /admin/users/{id}`, `POST /admin/users/{id}/credit-adjustments`.
 * The server refuses suspend and delete for a superadmin (D-039) and writes
 * every change to the Admin Activity Log.
 */
export type AdminUserActions = {
    suspend(
        id: number,
        input: { until: string | null; reason: string },
    ): Promise<ActionResult>;
    unsuspend(id: number, reason: string): Promise<ActionResult>;
    remove(id: number, reason: string): Promise<ActionResult>;
    /** `amount` is signed: positive adds, negative deducts. */
    adjustCredits(
        id: number,
        input: { amount: number; reason: string },
    ): Promise<ActionResult>;
};

function result(
    answer: HttpAnswer | null,
    success: string,
    failure: string,
): ActionResult {
    if (isOk(answer)) {
        return { ok: true, message: messageOf(answer, success) };
    }

    const errors = answer === null ? undefined : fieldErrorsOf(answer);

    return {
        ok: false,
        message: errors
            ? (Object.values(errors)[0] ?? failure)
            : messageOf(answer, failure),
        errors,
    };
}

const serverActions: AdminUserActions = {
    async suspend(id, input) {
        return result(
            await sendJson('post', suspendRoute.url(id), input),
            'Account suspended',
            "Couldn't suspend this account. Please try again.",
        );
    },

    async unsuspend(id, reason) {
        return result(
            await sendJson('delete', unsuspendRoute.url(id), { reason }),
            'Suspension ended',
            "Couldn't end this suspension. Please try again.",
        );
    },

    async remove(id, reason) {
        return result(
            await sendJson('delete', destroy.url(id), { reason }),
            'Account deleted',
            "Couldn't delete this account. Please try again.",
        );
    },

    async adjustCredits(id, input) {
        return result(
            await sendJson('post', adjustCreditsRoute.url(id), input),
            'Credits adjusted',
            "Couldn't adjust the credits. Please try again.",
        );
    },
};

let implementation: AdminUserActions = serverActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerAdminUserActions(actions: AdminUserActions): void {
    implementation = actions;
}

export function useAdminUserActions(): AdminUserActions {
    return {
        suspend: (id, input) => implementation.suspend(id, input),
        unsuspend: (id, reason) => implementation.unsuspend(id, reason),
        remove: (id, reason) => implementation.remove(id, reason),
        adjustCredits: (id, input) => implementation.adjustCredits(id, input),
    };
}
