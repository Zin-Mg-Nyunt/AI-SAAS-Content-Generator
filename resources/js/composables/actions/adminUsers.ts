import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Admin user management (HLD B5.3–B5.4; D-014). A reason is always required.
 *
 * Stage D (admin + 2FA only; the server refuses suspend and delete for admin
 * accounts, G-23, and protects the last active admin, G-21):
 * `POST /admin/users/{id}/suspensions`, `DELETE /admin/users/{id}/suspensions`,
 * `DELETE /admin/users/{id}`, `POST /admin/users/{id}/credit-adjustments`.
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

const notConnectedActions: AdminUserActions = {
    suspend: async () => notConnected,
    unsuspend: async () => notConnected,
    remove: async () => notConnected,
    adjustCredits: async () => notConnected,
};

let implementation: AdminUserActions = notConnectedActions;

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
