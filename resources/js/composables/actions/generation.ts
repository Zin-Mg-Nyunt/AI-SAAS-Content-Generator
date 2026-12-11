import {
    acknowledge,
    cancel,
    status,
    store,
    stream,
} from '@/actions/App/Http/Controllers/GenerationController';
import type { HttpAnswer } from '@/lib/http';
import { fieldErrorsOf, isOk, messageOf, sendJson } from '@/lib/http';
import type {
    ActiveGeneration,
    FinalGenerationStatus,
    GenerationCancelCredit,
    GenerationRequest,
    GenerationStatusInfo,
    GenerationStreamEvent,
} from '@/types';

/**
 * Generation transport (HLD A3, B2.1, C5–C6, U2; D-014, D-028 final): the only
 * way the generation engine (`useGeneration`) and the tracker talk to the
 * server. The server is authoritative for every status and credit outcome;
 * the browser never decides whether a cancel is refunded.
 *
 * The server transport (JSON bodies as in HLD A3):
 * - `start`: `POST /generations` (6/min limit). 202 → `{generation}` (queued).
 *   409 `{code: 'generation_active', message, generation}` → kind
 *   `generation_active` with the user's existing active generation (adopted,
 *   never a second POST). 422 `{message, errors}` → kind `rejected` with
 *   `errors`; 402/403/423/429 → `rejected`.
 * - `status`: `GET /generations/{id}/status` → `GenerationStatusInfo` (no text).
 * - `cancel`: `POST /generations/{id}/cancel {accept_charge}`. 200
 *   `{status: 'cancelled', credit}`; 409 `{code: 'output_started'}`; 409
 *   `{code: 'already_ended', status}`. Idempotent on the server.
 * - `acknowledge`: `POST /generations/{id}/acknowledge` → `{first}` (toast only
 *   when `first`, HLD C6.4).
 * - `stream`: `new EventSource('/generations/{id}/stream?last_event_id=n')`
 *   (a new EventSource can't send `Last-Event-ID`). Parsed `chunk` / `done` /
 *   `incomplete` / `error` / `cancelled` events (their `id:` is the seq) →
 *   `handlers.event`; the server's `queued` event → `handlers.queued`; its
 *   `reconnect` hint (≈60 s rollover, not a loss) → close and
 *   `handlers.rollover`; any other drop → close the EventSource at once (stop
 *   the browser's own retry) and `handlers.lost`; 404 → `handlers.gone`.
 *
 * Error kinds (HLD C6.1): `network` = no answer, timeout (10 s), HTTP 5xx or
 * 429 from the tracking limiter → a lost browser connection, never Failed.
 * `not_found` = 404 (tracking stops). `unauthenticated` = 401/419 (the normal
 * login redirect applies).
 */

export type TransportErrorKind = 'network' | 'not_found' | 'unauthenticated';

export type TransportError = {
    ok: false;
    kind: TransportErrorKind;
    message: string;
};

export type GenerationStartResult =
    | { ok: true; generation: ActiveGeneration }
    | {
          ok: false;
          kind: 'generation_active';
          message: string;
          generation: ActiveGeneration;
      }
    | {
          ok: false;
          kind: 'rejected';
          message: string;
          errors?: Record<string, string>;
      }
    | TransportError;

export type GenerationStatusResult =
    | { ok: true; info: GenerationStatusInfo }
    | TransportError;

export type GenerationCancelResult =
    | { ok: true; credit: GenerationCancelCredit }
    | { ok: false; kind: 'output_started'; message: string }
    | {
          ok: false;
          kind: 'already_ended';
          message: string;
          status: FinalGenerationStatus;
      }
    | TransportError;

export type GenerationAcknowledgeResult =
    | { ok: true; first: boolean }
    | TransportError;

export type GenerationStreamHandlers = {
    /** A stream event (chunk or final). May repeat seqs after a reconnect. */
    event(event: GenerationStreamEvent): void;
    /** The server says the generation is still queued: go back to polling. */
    queued(): void;
    /** The server's ~60 s `reconnect` hint: reopen at once (not a loss). */
    rollover(): void;
    /** The connection dropped without a final event: a browser connection loss. */
    lost(): void;
    /** 404: the generation no longer exists for this user. */
    gone(): void;
};

export type GenerationStreamHandle = {
    close(): void;
};

export type GenerationTransport = {
    start(request: GenerationRequest): Promise<GenerationStartResult>;
    status(id: string): Promise<GenerationStatusResult>;
    cancel(
        id: string,
        options: { acceptCharge: boolean },
    ): Promise<GenerationCancelResult>;
    acknowledge(id: string): Promise<GenerationAcknowledgeResult>;
    /** Opens the stream after `lastEventId` (0 = from the start / server replay). */
    stream(
        id: string,
        lastEventId: number,
        handlers: GenerationStreamHandlers,
    ): GenerationStreamHandle;
};

const GENERIC_ERROR = 'Something went wrong. Please try again.';

/** An unusable answer as an error kind (HLD C6.1); never a failed generation. */
function transportError(answer: HttpAnswer | null): TransportError {
    const kind: TransportErrorKind =
        answer?.status === 404
            ? 'not_found'
            : answer && [401, 403, 419].includes(answer.status)
              ? 'unauthenticated'
              : 'network';

    return { ok: false, kind, message: messageOf(answer, GENERIC_ERROR) };
}

/** Event types the server stores; each arrives with its seq as the SSE id. */
const STORED_EVENTS = ['chunk', 'done', 'incomplete', 'error', 'cancelled'];

const serverTransport: GenerationTransport = {
    async start(request) {
        const answer = await sendJson('post', store.url(), request);

        if (isOk(answer) && answer.data) {
            return {
                ok: true,
                generation: answer.data.generation as ActiveGeneration,
            };
        }

        if (answer?.status === 409 && answer.data?.generation) {
            return {
                ok: false,
                kind: 'generation_active',
                message: messageOf(answer, GENERIC_ERROR),
                generation: answer.data.generation as ActiveGeneration,
            };
        }

        if (answer && [402, 403, 409, 422, 423, 429].includes(answer.status)) {
            return {
                ok: false,
                kind: 'rejected',
                message: messageOf(answer, GENERIC_ERROR),
                errors: fieldErrorsOf(answer),
            };
        }

        return transportError(answer);
    },

    async status(id) {
        const answer = await sendJson('get', status.url(id));

        if (isOk(answer) && answer.data) {
            return {
                ok: true,
                info: answer.data as unknown as GenerationStatusInfo,
            };
        }

        if (answer?.status === 401) {
            // Signed out: the reload ends on the login page (HLD C6.1).
            window.location.reload();
        }

        return transportError(answer);
    },

    async cancel(id, { acceptCharge }) {
        const answer = await sendJson('post', cancel.url(id), {
            accept_charge: acceptCharge,
        });

        if (isOk(answer) && answer.data) {
            return {
                ok: true,
                credit: answer.data.credit as GenerationCancelCredit,
            };
        }

        const message = messageOf(answer, GENERIC_ERROR);

        if (answer?.status === 409 && answer.data?.code === 'output_started') {
            return { ok: false, kind: 'output_started', message };
        }

        if (answer?.status === 409 && answer.data?.code === 'already_ended') {
            return {
                ok: false,
                kind: 'already_ended',
                message,
                status: answer.data.status as FinalGenerationStatus,
            };
        }

        return transportError(answer);
    },

    async acknowledge(id) {
        const answer = await sendJson('post', acknowledge.url(id));

        return isOk(answer) && answer.data
            ? { ok: true, first: answer.data.first === true }
            : transportError(answer);
    },

    stream(id, lastEventId, handlers) {
        const source = new EventSource(
            stream.url(id, { query: { last_event_id: lastEventId } }),
        );
        let closed = false;

        const close = () => {
            closed = true;
            source.close();
        };
        /** Closed before reporting, so the browser never retries on its own. */
        const end = (report: () => void) => {
            if (!closed) {
                close();
                report();
            }
        };

        for (const type of STORED_EVENTS) {
            source.addEventListener(type, (event) => {
                // A dropped connection also fires `error`, but without data.
                // EventSource hides the HTTP status: the engine's status check
                // that follows finds out about a 404 or a sign-out.
                if (!('data' in event) || typeof event.data !== 'string') {
                    end(() => handlers.lost());

                    return;
                }

                if (closed) {
                    return;
                }

                handlers.event({
                    ...JSON.parse(event.data),
                    type,
                    seq: Number((event as MessageEvent).lastEventId),
                } as GenerationStreamEvent);
            });
        }

        source.addEventListener('queued', () => end(() => handlers.queued()));
        source.addEventListener('reconnect', () =>
            end(() => handlers.rollover()),
        );

        return { close };
    },
};

let implementation: GenerationTransport = serverTransport;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerGenerationTransport(
    transport: GenerationTransport,
): void {
    implementation = transport;
}

/** Delegates to the registered implementation at call time. */
export function useGenerationTransport(): GenerationTransport {
    return {
        start: (request) => implementation.start(request),
        status: (id) => implementation.status(id),
        cancel: (id, options) => implementation.cancel(id, options),
        acknowledge: (id) => implementation.acknowledge(id),
        stream: (id, lastEventId, handlers) =>
            implementation.stream(id, lastEventId, handlers),
    };
}
