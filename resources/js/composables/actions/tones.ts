import type { ToneFields } from '@/lib/tones';
import type { ActionResult } from './types';
import { notConnected } from './types';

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

const notConnectedActions: ToneActions = {
    create: async () => notConnected,
    update: async () => notConnected,
    remove: async () => notConnected,
};

let implementation: ToneActions = notConnectedActions;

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
