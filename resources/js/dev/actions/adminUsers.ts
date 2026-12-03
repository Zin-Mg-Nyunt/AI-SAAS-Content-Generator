import type { AdminUserActions } from '@/composables/actions/adminUsers';

/** Preview-only mock (D-014): accepts the change; a reload brings the mock back. */
export const mockAdminUserActions: AdminUserActions = {
    async suspend() {
        return { ok: true, message: 'User suspended.' };
    },
    async unsuspend() {
        return { ok: true, message: 'Suspension ended.' };
    },
    async remove() {
        return { ok: true, message: 'User deleted.' };
    },
    async adjustCredits(_id, { amount }) {
        return {
            ok: true,
            message: `Credits adjusted (${amount > 0 ? '+' : ''}${amount}).`,
        };
    },
};
