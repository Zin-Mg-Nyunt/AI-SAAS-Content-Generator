import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Content actions used by the Output Box after a generation completed (HLD
 * A6 U2, B4.2, G-28; D-014). The same record is also edited on Content
 * Detail (U3a, A6).
 *
 * Stage D: `save` sends `PATCH /content/{id}` with the editor HTML (the
 * server sanitises it, C7.4, and updates the same record in place: no
 * versions, no credits); `exportTxt` downloads `GET /content/{id}/export`
 * (the server converts the stored HTML to plain text, stores nothing).
 */
export type ContentActions = {
    save(id: string, html: string): Promise<ActionResult>;
    exportTxt(id: string): Promise<ActionResult>;
};

const notConnectedActions: ContentActions = {
    save: async () => notConnected,
    exportTxt: async () => notConnected,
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
    };
}
