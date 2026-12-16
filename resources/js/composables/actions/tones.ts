import type { ToneFields } from '@/lib/tones';
import type { ActionResult } from './types';
import { pageAction } from '@/lib/inertiaAction';
import { destroy, store, update } from '@/routes/tones';

/**
 * Custom tone actions (HLD U4, B5; D-014).
 *
 * Stage D: `create` posts to `POST /tones` (the 20-tone limit is checked under a
 * lock so two tabs can't both create the 20th), `update` to `PATCH /tones/{id}`,
 * `remove` to `DELETE /tones/{id}`; the page then reloads `customTones`.
 */
export type ToneActions = {
    create(fields: ToneFields): Promise<ActionResult>;
    update(id: number, fields: ToneFields): Promise<ActionResult>;
    remove(id: number): Promise<ActionResult>;
};

/**
 * The server redirects back to My Tones with its own toast and the fresh list, so the
 * result's message is empty on success.
 */
function send(
    method: 'post' | 'put' | 'delete',
    url: string,
    data: Record<string, unknown>,
    failure: string,
): Promise<ActionResult> {
    return pageAction('user/Tones', method, url, data, {
        success: '',
        failure,
    });
}

let implementation: ToneActions = {
    create: (fields) =>
        send('post', store.url(), fields, "We couldn't create the tone."),
    update: (id, fields) =>
        send('put', update.url(id), fields, "We couldn't save the tone."),
    remove: (id) =>
        send('delete', destroy.url(id), {}, "We couldn't delete the tone."),
};

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerToneActions(actions: ToneActions): void {
    implementation = actions;
}

export function useToneActions(): ToneActions {
    return {
        create: (fields) => implementation.create(fields),
        update: (id, fields) => implementation.update(id, fields),
        remove: (id) => implementation.remove(id),
    };
}
