import { useHttp } from '@inertiajs/vue3';
import { show } from '@/actions/App/Http/Controllers/ContentController';
import type { ContentCopy } from '@/types';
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

/** Loads the full text of one item for Copy; rejects when it can't. */
export type ContentCopyLoader = (id: string) => Promise<ContentCopy>;

let copyLoader: ContentCopyLoader | null = null;

/** Local UI preview only: the preview has no saved content to fetch (D-014). */
export function registerContentCopyLoader(loader: ContentCopyLoader): void {
    copyLoader = loader;
}

function isContentCopy(value: unknown): value is ContentCopy {
    const data = value as Partial<ContentCopy> | null;

    return (
        typeof data?.id === 'string' &&
        typeof data.content_html === 'string' &&
        typeof data.content_text === 'string'
    );
}

/**
 * Copy in Content History (D-050): the full text comes from the owner-only
 * show route as JSON, only when the user asks for it. Read-only, so it is
 * connected now rather than in Stage D. One request at a time per caller:
 * a new request on the same `useHttp` instance cancels the previous one.
 */
export function useContentCopyLoader(): ContentCopyLoader {
    const http = useHttp();

    return async (id) => {
        if (copyLoader) {
            return copyLoader(id);
        }

        const data: unknown = await http.submit(show(id));

        if (!isContentCopy(data) || data.id !== id) {
            throw new Error('Unexpected content response.');
        }

        return data;
    };
}
