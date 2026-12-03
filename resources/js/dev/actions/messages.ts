import type { MessageActions } from '@/composables/actions/messages';

/** Preview-only mock (D-014): accepts the change; a reload brings the mock back. */
export const mockMessageActions: MessageActions = {
    async setStatus(_id, status) {
        return { ok: true, message: `Marked as ${status}.` };
    },
};
