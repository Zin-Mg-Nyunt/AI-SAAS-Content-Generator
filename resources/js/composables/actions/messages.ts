import { updateMessage } from '@/actions/App/Http/Controllers/Admin/RecordsController';
import { isOk, messageOf, sendJson } from '@/lib/http';
import type { ContactMessageStatus } from '@/types';
import type { ActionResult } from './types';

/**
 * Contact Message status (HLD A7; D-014).
 *
 * `PATCH /admin/messages/{id}` with `{ status }`, superadmin only, audited.
 * Replies are never recorded; there is no Replied status.
 */
export type MessageActions = {
    setStatus(id: number, status: ContactMessageStatus): Promise<ActionResult>;
};

const serverActions: MessageActions = {
    async setStatus(id, status) {
        const answer = await sendJson('patch', updateMessage.url(id), {
            status,
        });

        return isOk(answer)
            ? {
                  ok: true,
                  message: messageOf(
                      answer,
                      status === 'read' ? 'Marked as read' : 'Marked as new',
                  ),
              }
            : {
                  ok: false,
                  message: messageOf(
                      answer,
                      "Couldn't update the message. Please try again.",
                  ),
              };
    },
};

let implementation: MessageActions = serverActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerMessageActions(actions: MessageActions): void {
    implementation = actions;
}

export function useMessageActions(): MessageActions {
    return {
        setStatus: (id, status) => implementation.setStatus(id, status),
    };
}
