import type {
    ActiveGenerationStatus,
    FinalGenerationStatus,
    GenerationCancelCredit,
    GenerationFailureCode,
    GenerationStatus,
    GenerationStreamEvent,
} from '@/types';

/**
 * Pure state of the Output Box generation (HLD A6 U2, C6, C6.1; D-021,
 * D-025, D-028 final). The engine (`useGeneration`) owns timers and the
 * transport; these functions only compute, so they are easy to test.
 *
 * Two separate things are tracked:
 * - `serverStatus`: the last status the **server** reported (queued,
 *   processing, streaming or a final status). Only the server ends a
 *   generation.
 * - `connection`: the **browser** transport state (connected, reconnecting,
 *   lost). It is never a server status, never ends the generation and never
 *   moves credit (C6.1).
 *
 * `phase` is what the page shows: `idle` (empty panel), `starting` (the POST
 * is on its way: Generate already disabled), `active` (the server status is
 * queued/processing/streaming) or `ended` (a final server status).
 */
export type GenerationPhase = 'idle' | 'starting' | 'active' | 'ended';

export type ConnectionState = 'connected' | 'reconnecting' | 'lost';

export type GenerationState = {
    phase: GenerationPhase;
    generationId: string | null;
    serverStatus: GenerationStatus | null;
    connection: ConnectionState;
    /** Every text piece received so far (Markdown from the model), in seq order. */
    text: string;
    /** Highest seq applied; events with seq ≤ this are duplicates. */
    lastSeq: number;
    /** True when this record was restored after a refresh / navigation (typing catch-up 3 s). */
    restored: boolean;
    contentId: string | null;
    contentHtml: string | null;
    failureCode: GenerationFailureCode | null;
    cancelCredit: GenerationCancelCredit | null;
};

export const ACTIVE_SERVER_STATUSES: readonly GenerationStatus[] = [
    'queued',
    'processing',
    'streaming',
];

export function initialGenerationState(
    patch: Partial<GenerationState> = {},
): GenerationState {
    return {
        phase: 'idle',
        generationId: null,
        serverStatus: null,
        connection: 'connected',
        text: '',
        lastSeq: 0,
        restored: false,
        contentId: null,
        contentHtml: null,
        failureCode: null,
        cancelCredit: null,
        ...patch,
    };
}

export function isActiveServerStatus(
    status: GenerationStatus,
): status is ActiveGenerationStatus {
    return ACTIVE_SERVER_STATUSES.includes(status);
}

export function isFinalServerStatus(
    status: GenerationStatus,
): status is FinalGenerationStatus {
    return !isActiveServerStatus(status);
}

/**
 * Generate stays disabled from the click until the server reports a final
 * status, whatever the connection state (D-028).
 */
export function blocksGenerate(state: GenerationState): boolean {
    return state.phase === 'starting' || state.phase === 'active';
}

/**
 * Cancel (D-028): while the server status is queued, processing or streaming,
 * only while connected, and not while a cancel request is in flight. The
 * browser never decides the credit outcome.
 */
export function canCancel(
    state: GenerationState,
    cancelling: boolean,
): boolean {
    return (
        state.phase === 'active' &&
        state.generationId !== null &&
        state.serverStatus !== null &&
        isActiveServerStatus(state.serverStatus) &&
        state.connection === 'connected' &&
        !cancelling
    );
}

/** What the page does next for a server status (start, resume, a poll or a check). */
export type ServerStatusAction = 'poll' | 'stream' | 'final-stream' | 'expired';

/**
 * Queued → poll; processing/streaming → open the stream. Completed, Failed,
 * Incomplete and Cancelled → open the stream after `lastSeq` to receive the
 * final event (HLD C6.2 replay table); Expired → no stream (status only).
 */
export function actionForServerStatus(
    status: GenerationStatus,
): ServerStatusAction {
    switch (status) {
        case 'queued':
            return 'poll';
        case 'processing':
        case 'streaming':
            return 'stream';
        case 'expired':
            return 'expired';
        default:
            return 'final-stream';
    }
}

/**
 * Applies one stream event. Returns the same object when the event is
 * ignored: a duplicate (seq ≤ lastSeq, e.g. replayed after a reconnect) or
 * anything after the generation ended. The text is kept for every outcome
 * (Failed and Cancelled too, D-025, D-028); it is page memory only.
 */
export function applyStreamEvent(
    state: GenerationState,
    event: GenerationStreamEvent,
): GenerationState {
    if (state.phase === 'ended' || event.seq <= state.lastSeq) {
        return state;
    }

    const base = {
        ...state,
        lastSeq: event.seq,
        connection: 'connected' as const,
    };

    switch (event.type) {
        case 'chunk':
            return {
                ...base,
                phase: 'active',
                serverStatus: 'streaming',
                text: state.text + event.text,
            };
        case 'done':
            return {
                ...base,
                phase: 'ended',
                serverStatus: 'completed',
                contentId: event.content_id,
                contentHtml: event.content_html,
            };
        case 'incomplete':
            return { ...base, phase: 'ended', serverStatus: 'incomplete' };
        case 'error':
            return {
                ...base,
                phase: 'ended',
                serverStatus: 'failed',
                failureCode: event.code,
            };
        case 'cancelled':
            return {
                ...base,
                phase: 'ended',
                serverStatus: 'cancelled',
                cancelCredit: event.credit,
            };
    }
}

/** HLD A6 U2 message table (D-021, D-027 Q3, D-028 final). */
export const GENERATION_MESSAGES = {
    queued: 'Waiting…',
    processing: 'Generating…',
    reconnecting: 'Reconnecting…',
    connectionLost:
        "We lost the connection to this generation. If it finishes, you'll find it in your Content History.",
    completed: 'Saved to your Content History.',
    incomplete:
        'This response was cut off because it reached the maximum length. It was not saved and no credit was used. You can copy it or start a new generation.',
    failed: 'Generation failed because of a technical problem. No credit was used. Please try again.',
    blocked: "This request couldn't be completed. No credit was used.",
    cancelledReleased: 'Generation cancelled. No credit was used.',
    cancelledCharged:
        'Generation cancelled. The credit was used because output had already started. The partial text was not saved.',
    expired:
        'The generation waited too long in the queue and was stopped. No credit was used. Please try again.',
    alreadyRunning: 'A generation is already running.',
} as const;

/** The cancel confirmation dialog, exact owner-approved copy (D-028 final K). */
export const CANCEL_DIALOG = {
    title: 'Cancel this generation?',
    body: "Output has started. Your credit won't be refunded, and partial text won't be saved.",
    keep: 'Keep generating',
    confirm: 'Cancel Generation',
} as const;

/** Background / unseen outcome toasts (HLD A6 U2, C6.4). Cancelled has none. */
export const GENERATION_NOTICE_TOASTS = {
    completed: 'Your earlier generation is ready and saved to Content History.',
    failed: 'Your earlier generation failed because of a technical problem. No credit was used.',
    incomplete:
        "Your earlier generation was cut off at the maximum length and wasn't saved. No credit was used.",
    expired:
        'Your earlier generation waited too long in the queue and was stopped. No credit was used.',
} as const;

/** The Output Box status line or outcome message for a state, or null (streaming text speaks for itself). */
export function outputMessage(state: GenerationState): string | null {
    if (state.phase === 'starting') {
        return GENERATION_MESSAGES.queued;
    }

    if (state.phase === 'active') {
        if (state.connection === 'reconnecting') {
            return GENERATION_MESSAGES.reconnecting;
        }

        if (state.connection === 'lost') {
            return GENERATION_MESSAGES.connectionLost;
        }

        if (state.serverStatus === 'queued') {
            return GENERATION_MESSAGES.queued;
        }

        return state.text === '' ? GENERATION_MESSAGES.processing : null;
    }

    if (state.phase !== 'ended') {
        return null;
    }

    switch (state.serverStatus) {
        case 'completed':
            return GENERATION_MESSAGES.completed;
        case 'incomplete':
            return GENERATION_MESSAGES.incomplete;
        case 'failed':
            return state.failureCode === 'blocked'
                ? GENERATION_MESSAGES.blocked
                : GENERATION_MESSAGES.failed;
        case 'cancelled':
            return state.cancelCredit === 'charged'
                ? GENERATION_MESSAGES.cancelledCharged
                : GENERATION_MESSAGES.cancelledReleased;
        case 'expired':
            return GENERATION_MESSAGES.expired;
        default:
            return null;
    }
}

/**
 * Reconnection schedule (HLD C6.1, D-021): attempts at loss time + 2, 6, 14,
 * 30 and 60 s (waits 2 → 4 → 8 → 16 → 30 s) inside one 60 s deadline anchored
 * to the loss time, so a refresh continues the same deadline.
 */
export const RECONNECT_OFFSETS_MS = [2000, 6000, 14000, 30000, 60000] as const;
export const CONNECTION_DEADLINE_MS = 60000;
/** After the deadline (Connection Lost): status every 30 s [Starting value]. */
export const LOST_CHECK_INTERVAL_MS = 30000;

/**
 * Milliseconds from `now` until the next scheduled attempt, or null when no
 * scheduled attempt is left (the deadline handles Connection Lost). After a
 * refresh the first attempt of this page view is due at once if its time has
 * passed; `attemptsMade` counts the attempts made in this page view.
 */
export function nextAttemptDelay(
    lossAt: number,
    now: number,
    attemptsMade: number,
): number | null {
    const remaining = RECONNECT_OFFSETS_MS.slice(attemptsMade).map(
        (offset) => lossAt + offset,
    );

    if (remaining.length === 0) {
        return null;
    }

    if (attemptsMade === 0 && remaining[0] <= now) {
        return 0;
    }

    const next = remaining.find((at) => at > now);

    return next === undefined ? null : next - now;
}
