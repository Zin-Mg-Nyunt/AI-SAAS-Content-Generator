import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Content actions (HLD B4.2, B4.3, G-28; D-014): the Output Box after a
 * generation completed (U2), Content History rows (U3) and Content Detail
 * (U3a).
 *
 * Stage D: `save` sends `PATCH /content/{id}` with the editor HTML (the
 * server sanitises it, C7.4, and updates the same record in place: no
 * versions, no credits); `exportTxt` downloads `GET /content/{id}/export/txt`
 * (the server converts the stored HTML to plain text, stores nothing);
 * `remove` sends `DELETE /content/{id}` (the row is deleted, the generation's
 * prompt cleared, its stream events removed; no refund, the ledger row stays).
 */
export type ContentActions = {
    save(id: string, html: string): Promise<ActionResult>;
    exportTxt(id: string): Promise<ActionResult>;
    remove(id: string): Promise<ActionResult>;
};

const notConnectedActions: ContentActions = {
    save: async () => notConnected,
    exportTxt: async () => notConnected,
    remove: async () => notConnected,
};

let implementation: ContentActions = notConnectedActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerContentActions(actions: ContentActions): void {
    implementation = actions;
}

export function useContentActions(): ContentActions {
    return {
        save: (id, html) => implementation.save(id, html),
        exportTxt: (id) => implementation.exportTxt(id),
        remove: (id) => implementation.remove(id),
    };
}
