import { useHttp } from '@inertiajs/vue3';
import {
    destroy,
    exportMethod as exportTxtRoute,
    show,
    update,
} from '@/actions/App/Http/Controllers/ContentController';
import { downloadTextFile } from '@/lib/download';
import { isOk, messageOf, sendJson } from '@/lib/http';
import type { ContentCopy } from '@/types';
import type { ActionResult } from './types';

/**
 * Content actions (HLD B4.2, B4.3, G-28; D-014): the Output Box after a
 * generation completed (U2), Content History rows (U3) and Content Detail
 * (U3a).
 *
 * `save` sends `PATCH /content/{id}` with the editor HTML (the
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

const SAVE_FAILED = "Couldn't save your changes. Please try again.";

const serverActions: ContentActions = {
    async save(id, html) {
        const answer = await sendJson('patch', update.url(id), {
            content_html: html,
        });

        return isOk(answer)
            ? { ok: true, message: 'Changes saved' }
            : { ok: false, message: messageOf(answer, SAVE_FAILED) };
    },

    async exportTxt(id) {
        const failed = {
            ok: false as const,
            message: "Couldn't export this content. Please try again.",
        };
        const answer = await sendJson('get', exportTxtRoute.url(id));

        if (!isOk(answer)) {
            return { ok: false, message: messageOf(answer, failed.message) };
        }

        const name = /filename="?([^";]+)"?/.exec(
            answer.response.headers.get('Content-Disposition') ?? '',
        );

        try {
            downloadTextFile(
                name?.[1] ?? 'content.txt',
                await answer.response.text(),
            );
        } catch {
            return failed;
        }

        return { ok: true, message: 'TXT file downloaded.' };
    },

    async remove(id) {
        const answer = await sendJson('delete', destroy.url(id));

        // Already gone (deleted in another tab): the wanted result.
        return answer?.status === 404 || isOk(answer)
            ? { ok: true, message: 'Content deleted.' }
            : {
                  ok: false,
                  message: messageOf(
                      answer,
                      "Couldn't delete this content. Please try again.",
                  ),
              };
    },
};

let implementation: ContentActions = serverActions;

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
