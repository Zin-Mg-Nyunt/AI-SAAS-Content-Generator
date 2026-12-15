import ContactMessageController from '@/actions/App/Http/Controllers/ContactMessageController';
import type { ContactFields } from '@/lib/contact';
import { fieldErrorsOf, isOk, messageOf, sendJson } from '@/lib/http';
import type { ActionResult } from './types';

/**
 * Contact form submission (HLD A4.2 §8, B5.6, D-014).
 *
 * A plain JSON post to `POST /contact`: the server validates, checks the
 * honeypot, minimum fill time and rate limit, and stores the message as New.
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

const SEND_FAILED = "We couldn't send your message. Please try again.";

const TOO_MANY =
    "You've sent several messages in a short time. Please wait a few minutes and try again.";

const serverActions: ContactActions = {
    async send(submission) {
        const answer = await sendJson(
            'post',
            ContactMessageController.store.url(),
            submission,
        );

        if (answer?.status === 429) {
            return { ok: false, message: TOO_MANY };
        }

        if (!isOk(answer)) {
            return {
                ok: false,
                message: messageOf(answer, SEND_FAILED),
                errors: answer ? fieldErrorsOf(answer) : undefined,
            };
        }

        const message = answer.data?.message;

        return {
            ok: true,
            message:
                typeof message === 'string' && message !== ''
                    ? message
                    : 'Message sent.',
        };
    },
};

let implementation: ContactActions = serverActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerContactActions(actions: ContactActions): void {
    implementation = actions;
}

export function useContactActions(): ContactActions {
    return {
        send: (submission) => implementation.send(submission),
    };
}
