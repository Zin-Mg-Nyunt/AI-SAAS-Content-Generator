import type { ContactMessageStatus } from '@/types';
import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Contact Message status (HLD A7; D-014).
 *
 * Stage D: `PATCH /admin/messages/{id}` with `{ status }`, admin only. Replies
 * are never recorded; there is no Replied status.
 */
export type MessageActions = {
    setStatus(id: number, status: ContactMessageStatus): Promise<ActionResult>;
};

const notConnectedActions: MessageActions = {
    setStatus: async () => notConnected,
};

let implementation: MessageActions = notConnectedActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerMessageActions(actions: MessageActions): void {
    implementation = actions;
}

export function useMessageActions(): MessageActions {
    return {
        setStatus: (id, status) => implementation.setStatus(id, status),
    };
}
