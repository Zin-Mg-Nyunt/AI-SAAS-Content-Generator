import type {
    ActiveGeneration,
    FinalGenerationStatus,
    GenerationCancelCredit,
    GenerationRequest,
    GenerationStatusInfo,
    GenerationStreamEvent,
} from '@/types';
import { notConnected } from './types';

/**
 * Generation transport (HLD A3, B2.1, C5–C6, U2; D-014, D-028 final): the only
 * way the generation engine (`useGeneration`) and the tracker talk to the
 * server. The server is authoritative for every status and credit outcome;
 * the browser never decides whether a cancel is refunded.
 *
 * Stage D implementation (JSON bodies as in HLD A3):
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

const notConnectedError: TransportError = {
    ok: false,
    kind: 'network',
    message: notConnected.message,
};

const notConnectedTransport: GenerationTransport = {
    start: async () => ({
        ok: false,
        kind: 'rejected',
        message: notConnected.message,
    }),
    status: async () => notConnectedError,
    cancel: async () => notConnectedError,
    acknowledge: async () => notConnectedError,
    stream(_id, _lastEventId, handlers) {
        let closed = false;

        // Async, like a real connection attempt, so the UI never hangs.
        queueMicrotask(() => {
            if (!closed) {
                handlers.lost();
            }
        });

        return {
            close() {
                closed = true;
            },
        };
    },
};

let implementation: GenerationTransport = notConnectedTransport;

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
