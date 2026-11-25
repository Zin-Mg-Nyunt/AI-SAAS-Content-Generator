import type { ContactFields } from '@/lib/contact';
import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Contact form submission (HLD A4.2 §8, B5.6, D-014).
 *
 * Stage D: replace the default with an Inertia post to `POST /contact`; the server
 * validates, checks the honeypot, minimum fill time and rate limit, and stores the
 * message as New. Remove the register hook.
 */
export type ContactSubmission = ContactFields & {
    /** Honeypot: hidden from people, so a filled value means a bot. */
    website: string;
    /** When the form was first shown (ms since epoch), for the minimum fill time. */
    started_at: number;
};

export type ContactActions = {
    send(submission: ContactSubmission): Promise<ActionResult>;
};

let implementation: ContactActions = {
    send: async () => notConnected,
};

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerContactActions(actions: ContactActions): void {
    implementation = actions;
}

export function useContactActions(): ContactActions {
    return {
        send: (submission) => implementation.send(submission),
    };
}
