import type { ComputedRef, Ref } from 'vue';
import {
    computed,
    onMounted,
    onScopeDispose,
    readonly,
    ref,
    shallowRef,
    watch,
} from 'vue';
import type {
    GenerationStreamHandle,
    GenerationTransport,
} from '@/composables/actions/generation';
import { useGenerationTransport } from '@/composables/actions/generation';
import type { GenerationTrackerLink } from '@/composables/useGenerationTracker';
import { generationTracker } from '@/composables/useGenerationTracker';
import type { GenerationState } from '@/lib/generationState';
import {
    CONNECTION_DEADLINE_MS,
    GENERATION_MESSAGES,
    LOST_CHECK_INTERVAL_MS,
    actionForServerStatus,
    applyStreamEvent,
    blocksGenerate,
    canCancel as canCancelState,
    initialGenerationState,
    isActiveServerStatus,
    nextAttemptDelay,
} from '@/lib/generationState';
import type {
    GenerationCancelCredit,
    GenerationRequest,
    GenerationStatus,
    OutputOwner,
} from '@/types';

/** HLD C6 / U2: status poll interval while queued [Starting value: 2 s]. */
export const POLL_INTERVAL_MS = 2000;

/** sessionStorage key of a generation's loss time (HLD C6.1: survives a refresh in this tab). */
export const LOSS_STORAGE_PREFIX = 'generation-loss:';

export type GenerationStartOutcome =
    | { ok: true; id: string }
    | {
          ok: false;
          message: string;
          errors?: Record<string, string>;
          /** 409 `generation_active`: the existing generation was adopted (no second POST). */
          adopted?: boolean;
      };

export type GenerationCancelOutcome =
    | { ok: true }
    /** 409 `output_started`: the confirmation dialog is now open. */
    | { ok: false; confirm: true }
    | { ok: false; confirm?: false; message: string };

export type GenerationEngineHooks = {
    /** The server accepted the request (credit reserved). Stage D: refresh shared credits. */
    onStarted?: (id: string) => void;
    /** A final server status was applied. Stage D: refresh shared credits / history. */
    onFinished?: (status: GenerationStatus) => void;
};

export type GenerationEngineOptions = {
    hooks?: GenerationEngineHooks;
    /** The app-level tracker (HLD C6.3/C6.4); a no-op link when omitted. */
    tracker?: GenerationTrackerLink;
    /** Injected for tests; defaults to `window.sessionStorage` when available. */
    storage?: Pick<Storage, 'getItem' | 'setItem' | 'removeItem'> | null;
    now?: () => number;
};

export type GenerationEngine = {
    state: Readonly<Ref<GenerationState>>;
    /** A cancel request is on its way (Cancel and the dialog confirm are disabled). */
    cancelling: Readonly<Ref<boolean>>;
    /** The confirmation dialog after a 409 `output_started` (D-028 final). */
    confirmOpen: Readonly<Ref<boolean>>;
    /** Generate disabled: from the click until a final server status (D-028). */
    isBlocking: ComputedRef<boolean>;
    /** Queued, processing or streaming; connected; no cancel in flight. */
    canCancel: ComputedRef<boolean>;
    /** The dialog's confirm button: still active and connected, no cancel in flight. */
    canConfirmCancel: ComputedRef<boolean>;
    /** One POST; never called by resume, polling or reconnects. */
    start(request: GenerationRequest): Promise<GenerationStartOutcome>;
    /** Follows an existing active generation by id (page props, 409 adoption). */
    resume(
        generation: Pick<OutputOwner, 'id' | 'status'>,
        options?: { restored?: boolean },
    ): void;
    /** First cancel request, always without `accept_charge` (D-028 final). */
    cancel(): Promise<GenerationCancelOutcome>;
    /** "Cancel Generation" in the dialog: repeats the cancel with `accept_charge: true`. */
    confirmCancel(): Promise<GenerationCancelOutcome>;
    /** "Keep generating": closes the dialog, nothing is sent. */
    keepGenerating(): void;
    /** "New generation": back to idle, clears the text. Ignored while active. */
    reset(): void;
    /** Stops polling, timers and the stream (page left); tracking moves to the background. */
    dispose(): void;
};

type StorageLike = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

function defaultStorage(): StorageLike | null {
    try {
        return typeof window !== 'undefined' ? window.sessionStorage : null;
    } catch {
        return null;
    }
}

const noTracker: GenerationTrackerLink = {
    claim: () => undefined,
    release: () => undefined,
    ended: () => undefined,
};

const networkMessage =
    "We couldn't reach the server. Check your connection and try again.";

/**
 * The shared generation engine (HLD U2, C6, C6.1; D-021, D-025, D-028 final)
 * used by the Generate page and the Dashboard's Quick Generate.
 *
 * - Queued: polls `status` every 2 s; processing/streaming: opens the stream
 *   after `lastSeq`, ignores duplicate seqs; a final event ends it.
 * - A failed request or a dropped stream is a **browser** connection loss:
 *   "Reconnecting…" with attempts at loss + 2, 6, 14, 30, 60 s (loss time in
 *   sessionStorage, so a refresh continues the deadline); after 60 s
 *   Connection Lost, then a status check every 30 s and at once on `online`
 *   or when the tab becomes visible. Text is kept, Generate and Cancel stay
 *   disabled, nothing is ever Failed or POSTed because of it.
 * - Cancel: always first without `accept_charge`; 409 `output_started` opens
 *   the dialog; confirm resends with `accept_charge: true`; 409
 *   `already_ended` follows the server's final status.
 *
 * Every async callback carries the "session" it belongs to; after a new
 * start/resume/reset/dispose stale callbacks are ignored.
 */
export function createGenerationEngine(
    transport: GenerationTransport,
    options: GenerationEngineOptions = {},
): GenerationEngine {
    const hooks = options.hooks ?? {};
    const tracker = options.tracker ?? noTracker;
    const storage =
        options.storage === undefined ? defaultStorage() : options.storage;
    const now = options.now ?? (() => Date.now());

    const state = shallowRef<GenerationState>(initialGenerationState());
    const cancelling = ref(false);
    const confirmOpen = ref(false);

    let session = 0;
    let disposed = false;
    let pollTimer: ReturnType<typeof setTimeout> | null = null;
    let attemptTimer: ReturnType<typeof setTimeout> | null = null;
    let deadlineTimer: ReturnType<typeof setTimeout> | null = null;
    let stream: GenerationStreamHandle | null = null;
    let streamAttempt = 0;
    let lossAt: number | null = null;
    let attemptsMade = 0;
    let attemptInFlight = false;

    const isBlocking = computed(() => blocksGenerate(state.value));
    const canCancel = computed(() =>
        canCancelState(state.value, cancelling.value),
    );
    const canConfirmCancel = computed(
        () =>
            confirmOpen.value &&
            state.value.phase === 'active' &&
            state.value.connection === 'connected' &&
            !cancelling.value,
    );

    function set(patch: Partial<GenerationState>): void {
        state.value = { ...state.value, ...patch };
    }

    function clearPoll(): void {
        if (pollTimer !== null) {
            clearTimeout(pollTimer);
            pollTimer = null;
        }
    }

    function clearLossTimers(): void {
        if (attemptTimer !== null) {
            clearTimeout(attemptTimer);
            attemptTimer = null;
        }

        if (deadlineTimer !== null) {
            clearTimeout(deadlineTimer);
            deadlineTimer = null;
        }
    }

    function closeStream(): void {
        streamAttempt++;
        stream?.close();
        stream = null;
    }

    function stopAll(): void {
        clearPoll();
        clearLossTimers();
        closeStream();
    }

    function storageKey(id: string): string {
        return `${LOSS_STORAGE_PREFIX}${id}`;
    }

    function readLoss(id: string): number | null {
        try {
            const value = storage?.getItem(storageKey(id));

            return value ? Number(value) || null : null;
        } catch {
            return null;
        }
    }

    function writeLoss(id: string, at: number): void {
        try {
            storage?.setItem(storageKey(id), String(at));
        } catch {
            // Memory only: a refresh then restarts the deadline (HLD C6.1).
        }
    }

    function clearLoss(): void {
        const id = state.value.generationId;

        lossAt = null;
        attemptsMade = 0;
        clearLossTimers();

        if (id !== null) {
            try {
                storage?.removeItem(storageKey(id));
            } catch {
                // Nothing stored.
            }
        }
    }

    /** Starts a new session: older callbacks become stale. */
    function begin(next: GenerationState): number {
        stopAll();
        lossAt = null;
        attemptsMade = 0;
        attemptInFlight = false;
        cancelling.value = false;
        confirmOpen.value = false;
        state.value = next;

        return ++session;
    }

    /** A final server status: stop everything, keep the text (D-025, D-028). */
    function finish(next: GenerationState): void {
        clearLoss();
        stopAll();
        cancelling.value = false;
        confirmOpen.value = false;
        state.value = { ...next, phase: 'ended', connection: 'connected' };

        const id = next.generationId;

        if (id !== null) {
            tracker.ended(id);

            // Shown in the panel = acknowledged silently (HLD C6.4). A cancel is
            // acknowledged by the server in the cancel transaction itself.
            if (next.serverStatus !== 'cancelled') {
                void transport.acknowledge(id);
            }
        }

        if (next.serverStatus !== null) {
            hooks.onFinished?.(next.serverStatus);
        }
    }

    /** 404: the generation no longer exists for this user; tracking stops, the box is cleared. */
    function gone(): void {
        const id = state.value.generationId;

        clearLoss();
        begin(initialGenerationState());

        if (id !== null) {
            tracker.ended(id);
        }
    }

    function follow(own: number, status: GenerationStatus): void {
        if (own !== session) {
            return;
        }

        switch (actionForServerStatus(status)) {
            case 'poll':
                set({ phase: 'active', serverStatus: 'queued' });
                schedulePoll(own);
                break;
            case 'stream':
                set({ phase: 'active', serverStatus: status });
                openStream(own);
                break;
            case 'final-stream':
                // The stream delivers the final event (and any text after lastSeq).
                openStream(own);
                break;
            case 'expired':
                finish({ ...state.value, serverStatus: 'expired' });
                break;
        }
    }

    function schedulePoll(own: number): void {
        clearPoll();
        pollTimer = setTimeout(() => {
            pollTimer = null;
            void poll(own);
        }, POLL_INTERVAL_MS);
    }

    async function poll(own: number): Promise<void> {
        const id = state.value.generationId;

        if (id === null) {
            return;
        }

        const result = await transport.status(id);

        if (own !== session || state.value.phase !== 'active') {
            return;
        }

        if (result.ok) {
            follow(own, result.info.status);

            return;
        }

        handleRequestError(own, result.kind);
    }

    function handleRequestError(
        own: number,
        kind: 'network' | 'not_found' | 'unauthenticated',
    ): void {
        if (own !== session) {
            return;
        }

        if (kind === 'not_found') {
            gone();
        } else if (kind === 'unauthenticated') {
            // The session ended: the normal login redirect applies (HLD C6.1).
            stopAll();
        } else {
            connectionLost(own);
        }
    }

    // ---- Browser connection loss (HLD C6.1) --------------------------------

    function connectionLost(own: number, storedAt: number | null = null): void {
        const id = state.value.generationId;

        if (own !== session || id === null) {
            return;
        }

        clearPoll();
        closeStream();

        if (lossAt === null) {
            lossAt = storedAt ?? readLoss(id) ?? now();
            writeLoss(id, lossAt);
        }

        const pastDeadline = now() - lossAt >= CONNECTION_DEADLINE_MS;

        set({ connection: pastDeadline ? 'lost' : 'reconnecting' });

        if (!pastDeadline && deadlineTimer === null) {
            deadlineTimer = setTimeout(
                () => {
                    deadlineTimer = null;

                    if (
                        own === session &&
                        state.value.connection !== 'connected'
                    ) {
                        set({ connection: 'lost' });
                    }
                },
                lossAt + CONNECTION_DEADLINE_MS - now(),
            );
        }

        scheduleAttempt(own);
    }

    function scheduleAttempt(own: number): void {
        if (attemptTimer !== null || lossAt === null || attemptInFlight) {
            return;
        }

        let delay = nextAttemptDelay(lossAt, now(), attemptsMade);

        if (delay === null) {
            // No scheduled attempt left: Connection Lost checks every 30 s
            // (one at once if nothing was tried in this page view yet).
            delay = attemptsMade === 0 ? 0 : LOST_CHECK_INTERVAL_MS;
        }

        attemptTimer = setTimeout(() => {
            attemptTimer = null;
            void attempt(own);
        }, delay);
    }

    /** One status check while the connection is lost; never a POST. */
    async function attempt(own: number): Promise<void> {
        const id = state.value.generationId;

        if (own !== session || id === null || attemptInFlight) {
            return;
        }

        attemptsMade++;
        attemptInFlight = true;

        const result = await transport.status(id);

        attemptInFlight = false;

        if (own !== session || state.value.phase !== 'active') {
            return;
        }

        if (result.ok) {
            clearLoss();
            set({ connection: 'connected' });
            follow(own, result.info.status);

            return;
        }

        if (result.kind !== 'network') {
            handleRequestError(own, result.kind);

            return;
        }

        if (lossAt !== null && now() - lossAt >= CONNECTION_DEADLINE_MS) {
            set({ connection: 'lost' });
        }

        scheduleAttempt(own);
    }

    /** `online` event or the tab became visible again: check at once (D-028). */
    function checkNow(): void {
        if (
            disposed ||
            state.value.phase !== 'active' ||
            state.value.connection !== 'lost' ||
            attemptInFlight
        ) {
            return;
        }

        clearLossTimers();
        void attempt(session);
    }

    const onOnline = (): void => checkNow();
    const onVisibility = (): void => {
        if (document.visibilityState === 'visible') {
            checkNow();
        }
    };

    if (typeof window !== 'undefined') {
        window.addEventListener('online', onOnline);
        document.addEventListener('visibilitychange', onVisibility);
    }

    // ---- Stream -------------------------------------------------------------

    function openStream(own: number): void {
        const id = state.value.generationId;

        if (id === null || own !== session) {
            return;
        }

        closeStream();

        const attemptId = streamAttempt;
        const current = (): boolean =>
            own === session && attemptId === streamAttempt;

        stream = transport.stream(id, state.value.lastSeq, {
            event(event) {
                if (!current()) {
                    return;
                }

                const next = applyStreamEvent(state.value, event);

                if (next === state.value) {
                    return;
                }

                if (next.phase === 'ended') {
                    finish(next);

                    return;
                }

                state.value = next;
            },
            queued() {
                if (!current()) {
                    return;
                }

                closeStream();
                set({ serverStatus: 'queued' });
                schedulePoll(own);
            },
            rollover() {
                if (current()) {
                    openStream(own);
                }
            },
            lost() {
                if (current()) {
                    connectionLost(own);
                }
            },
            gone() {
                if (current()) {
                    gone();
                }
            },
        });
    }

    // ---- Public API ---------------------------------------------------------

    async function start(
        request: GenerationRequest,
    ): Promise<GenerationStartOutcome> {
        if (disposed || isBlocking.value) {
            return { ok: false, message: GENERATION_MESSAGES.alreadyRunning };
        }

        // Generate is disabled from this moment (D-028).
        const own = begin(initialGenerationState({ phase: 'starting' }));
        const result = await transport.start(request);

        if (own !== session) {
            return result.ok
                ? { ok: true, id: result.generation.id }
                : { ok: false, message: result.message };
        }

        if (result.ok) {
            set({
                phase: 'active',
                generationId: result.generation.id,
                serverStatus: result.generation.status,
            });
            tracker.claim(result.generation.id, result.generation.status);
            hooks.onStarted?.(result.generation.id);
            follow(own, result.generation.status);

            return { ok: true, id: result.generation.id };
        }

        if (result.kind === 'generation_active') {
            // Another tab or device started one: it becomes this box's owner
            // and is restored like after a refresh (HLD C6.3). Never a second POST.
            state.value = initialGenerationState();
            resume(result.generation, { restored: true });

            return {
                ok: false,
                message: GENERATION_MESSAGES.alreadyRunning,
                adopted: true,
            };
        }

        // Rejected (validation, credits, maintenance, rate limit) or no answer:
        // Generate is enabled again at once, subject to the other block reasons.
        state.value = initialGenerationState();

        return result.kind === 'rejected'
            ? { ok: false, message: result.message, errors: result.errors }
            : { ok: false, message: result.message };
    }

    function resume(
        generation: Pick<OutputOwner, 'id' | 'status'>,
        resumeOptions: { restored?: boolean } = {},
    ): void {
        if (
            disposed ||
            state.value.generationId === generation.id ||
            !isActiveServerStatus(generation.status)
        ) {
            return;
        }

        const own = begin(
            initialGenerationState({
                phase: 'active',
                generationId: generation.id,
                serverStatus: generation.status,
                restored: resumeOptions.restored ?? true,
            }),
        );

        tracker.claim(generation.id, generation.status);

        // A loss before the refresh continues with its original deadline.
        const storedLoss = readLoss(generation.id);

        if (storedLoss !== null) {
            connectionLost(own, storedLoss);

            return;
        }

        follow(own, generation.status);
    }

    function cancelledWith(credit: GenerationCancelCredit): void {
        finish({
            ...state.value,
            serverStatus: 'cancelled',
            cancelCredit: credit,
        });
    }

    async function sendCancel(
        acceptCharge: boolean,
    ): Promise<GenerationCancelOutcome> {
        const id = state.value.generationId;
        const own = session;

        if (id === null) {
            return { ok: false, message: networkMessage };
        }

        cancelling.value = true;

        const result = await transport.cancel(id, { acceptCharge });

        if (own !== session) {
            return { ok: true };
        }

        cancelling.value = false;

        if (result.ok) {
            cancelledWith(result.credit);

            return { ok: true };
        }

        switch (result.kind) {
            case 'output_started':
                // Nothing was cancelled or charged; the user decides (D-028 final).
                confirmOpen.value = true;

                return { ok: false, confirm: true };
            case 'already_ended':
                confirmOpen.value = false;
                follow(own, result.status);

                return { ok: true };
            case 'not_found':
                gone();

                return { ok: true };
            default:
                return { ok: false, message: result.message || networkMessage };
        }
    }

    async function cancel(): Promise<GenerationCancelOutcome> {
        if (!canCancel.value) {
            return {
                ok: false,
                message: 'This generation can’t be cancelled right now.',
            };
        }

        return sendCancel(false);
    }

    async function confirmCancel(): Promise<GenerationCancelOutcome> {
        if (!canConfirmCancel.value) {
            return {
                ok: false,
                message: 'Reconnect first, then try again.',
            };
        }

        return sendCancel(true);
    }

    function keepGenerating(): void {
        confirmOpen.value = false;
    }

    function reset(): void {
        if (disposed || isBlocking.value) {
            return;
        }

        begin(initialGenerationState());
    }

    function dispose(): void {
        const id = state.value.generationId;
        const active = state.value.phase === 'active';

        disposed = true;
        session++;
        stopAll();

        if (typeof window !== 'undefined') {
            window.removeEventListener('online', onOnline);
            document.removeEventListener('visibilitychange', onVisibility);
        }

        // Still running: the tracker follows it in the background (HLD C6.3).
        if (id !== null && active) {
            tracker.release(id);
        }
    }

    return {
        state: readonly(state) as Readonly<Ref<GenerationState>>,
        cancelling: readonly(cancelling),
        confirmOpen: readonly(confirmOpen),
        isBlocking,
        canCancel,
        canConfirmCancel,
        start,
        resume,
        cancel,
        confirmCancel,
        keepGenerating,
        reset,
        dispose,
    };
}

/** Engine over the given transport, disposed with the current scope (unmount). */
export function useGenerationEngine(
    transport: GenerationTransport,
    options: GenerationEngineOptions = {},
): GenerationEngine {
    const engine = createGenerationEngine(transport, options);

    onScopeDispose(() => engine.dispose());

    return engine;
}

export type PageGeneration = GenerationEngine & {
    /**
     * Generate is blocked by a generation: this box's engine is starting or
     * active, the owner from the props hasn't been handed to the engine yet
     * (before mount), or the tracker knows another active generation of the
     * user (another tab, D-028).
     */
    isRunning: ComputedRef<boolean>;
};

/**
 * The engine for a page with an Output Box (Generate, Dashboard): uses the
 * registered transport and the app-level tracker, resumes the active owner
 * once mounted (never a new start; restored text types out with the 3 s
 * catch-up) and stops the stream on unmount; the tracker then follows the
 * generation in the background. Ended owners are not followed: a Completed
 * one is shown from `ownerContent`, other outcomes leave the panel empty.
 */
export function useGeneration(options: {
    owner: () => Pick<OutputOwner, 'id' | 'status'> | null;
    hooks?: GenerationEngineHooks;
}): PageGeneration {
    const tracker = generationTracker();
    const engine = useGenerationEngine(useGenerationTransport(), {
        hooks: options.hooks,
        tracker,
    });
    const handedOver = ref<string | null>(null);
    let mounted = false;

    /** The owner: the tracker's active generation (learned elsewhere) or the props' one. */
    function owner(): Pick<OutputOwner, 'id' | 'status'> | null {
        return tracker.active.value ?? options.owner();
    }

    function sync(): void {
        const current = owner();

        if (
            !mounted ||
            current === null ||
            current.id === handedOver.value ||
            tracker.hasEnded(current.id) ||
            !isActiveServerStatus(current.status) ||
            engine.isBlocking.value
        ) {
            return;
        }

        handedOver.value = current.id;
        engine.resume(current, { restored: true });
    }

    onMounted(() => {
        mounted = true;
        sync();
    });
    watch(() => owner()?.id, sync);

    const isRunning = computed(() => {
        const current = owner();

        return (
            engine.isBlocking.value ||
            (current !== null &&
                isActiveServerStatus(current.status) &&
                !tracker.hasEnded(current.id) &&
                current.id !== engine.state.value.generationId)
        );
    });

    return { ...engine, isRunning };
}
