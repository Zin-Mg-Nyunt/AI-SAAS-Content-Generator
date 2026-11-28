import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope } from 'vue';
import type {
    GenerationCancelResult,
    GenerationStatusResult,
    GenerationStreamHandlers,
    GenerationTransport,
} from '@/composables/actions/generation';
import {
    registerGenerationTransport,
    useGenerationTransport,
} from '@/composables/actions/generation';
import {
    LOSS_STORAGE_PREFIX,
    POLL_INTERVAL_MS,
    createGenerationEngine,
    useGenerationEngine,
} from '@/composables/useGeneration';
import {
    CANCEL_DIALOG,
    GENERATION_MESSAGES,
    outputMessage,
} from '@/lib/generationState';
import type {
    GenerationRequest,
    GenerationStatus,
    GenerationStatusInfo,
} from '@/types';

const request: GenerationRequest = {
    template_id: 1,
    prompt: 'Weekend brunch',
    tone_type: 'system',
    tone_id: 1,
    language: 'en',
    client_request_id: 'req-1',
};

type OpenStream = {
    id: string;
    lastSeq: number;
    handlers: GenerationStreamHandlers;
    closed: boolean;
};

function info(status: GenerationStatus, id = 'gen-1'): GenerationStatusResult {
    const value: GenerationStatusInfo = {
        id,
        status,
        ended_at: null,
        replay_available: true,
        content_id: null,
        failure_code: null,
    };

    return { ok: true, info: value };
}

const networkError: GenerationStatusResult = {
    ok: false,
    kind: 'network',
    message: 'offline',
};

/** Scriptable transport: statuses are answered in order, streams are driven by the test. */
function fakeTransport(statuses: GenerationStatusResult[] = []) {
    const streams: OpenStream[] = [];
    const queue = [...statuses];
    let fallback: GenerationStatusResult = info('queued');
    const cancelResults: GenerationCancelResult[] = [];

    const transport = {
        start: vi.fn<GenerationTransport['start']>(async () => ({
            ok: true as const,
            generation: {
                id: 'gen-1',
                status: 'queued' as const,
                created_at: '2026-11-28T09:00:00Z',
            },
        })),
        status: vi.fn<GenerationTransport['status']>(
            async () => queue.shift() ?? fallback,
        ),
        cancel: vi.fn<GenerationTransport['cancel']>(
            async () =>
                cancelResults.shift() ?? { ok: true, credit: 'released' },
        ),
        acknowledge: vi.fn<GenerationTransport['acknowledge']>(async () => ({
            ok: true as const,
            first: true,
        })),
        stream: vi.fn<GenerationTransport['stream']>(
            (id, lastSeq, handlers) => {
                const open: OpenStream = {
                    id,
                    lastSeq,
                    handlers,
                    closed: false,
                };

                streams.push(open);

                return {
                    close() {
                        open.closed = true;
                    },
                };
            },
        ),
    };

    return {
        transport,
        streams,
        latest: (): OpenStream => streams[streams.length - 1]!,
        setFallback(result: GenerationStatusResult) {
            fallback = result;
        },
        queueCancel(...results: GenerationCancelResult[]) {
            cancelResults.push(...results);
        },
    };
}

function fakeTracker() {
    return { claim: vi.fn(), release: vi.fn(), ended: vi.fn() };
}

function memoryStorage(initial: Record<string, string> = {}) {
    const data = new Map(Object.entries(initial));

    return {
        data,
        getItem: (key: string) => data.get(key) ?? null,
        setItem: (key: string, value: string) => void data.set(key, value),
        removeItem: (key: string) => void data.delete(key),
    };
}

/** Starts a generation and drives it to an open stream (processing). */
async function startStreaming(
    fake: ReturnType<typeof fakeTransport>,
    options: Parameters<typeof createGenerationEngine>[1] = {},
) {
    const engine = createGenerationEngine(fake.transport, {
        storage: memoryStorage(),
        ...options,
    });

    fake.setFallback(info('processing'));
    await engine.start(request);
    await vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS);

    return engine;
}

beforeEach(() => {
    vi.useFakeTimers({ now: 1_000_000 });
});

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
});

describe('generation transport (D-014)', () => {
    it('is not connected by default and reports a lost stream, never a failure', async () => {
        const transport = useGenerationTransport();

        await expect(transport.start(request)).resolves.toEqual({
            ok: false,
            kind: 'rejected',
            message: 'This action is not connected yet.',
        });
        await expect(transport.status('x')).resolves.toMatchObject({
            ok: false,
            kind: 'network',
        });
        await expect(
            transport.cancel('x', { acceptCharge: false }),
        ).resolves.toMatchObject({ ok: false, kind: 'network' });

        const lost = vi.fn();

        transport.stream('x', 0, {
            event: vi.fn(),
            queued: vi.fn(),
            rollover: vi.fn(),
            lost,
            gone: vi.fn(),
        });
        await Promise.resolve();

        expect(lost).toHaveBeenCalledOnce();
    });

    it('delegates to a registered transport', async () => {
        const { transport } = fakeTransport();
        const caller = useGenerationTransport();

        registerGenerationTransport(transport);
        await caller.start(request);
        await caller.cancel('gen-1', { acceptCharge: true });

        expect(transport.start).toHaveBeenCalledOnce();
        expect(transport.cancel).toHaveBeenCalledWith('gen-1', {
            acceptCharge: true,
        });
    });
});

describe('start and the one-per-user Generate rule (D-028)', () => {
    it('blocks Generate from the click, before the server answers', async () => {
        const fake = fakeTransport();
        let resolveStart: (
            value: Awaited<ReturnType<GenerationTransport['start']>>,
        ) => void = () => undefined;

        fake.transport.start.mockImplementationOnce(
            () => new Promise((resolve) => (resolveStart = resolve)),
        );

        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });
        const pending = engine.start(request);

        expect(engine.state.value.phase).toBe('starting');
        expect(engine.isBlocking.value).toBe(true);
        await expect(engine.start(request)).resolves.toEqual({
            ok: false,
            message: GENERATION_MESSAGES.alreadyRunning,
        });

        resolveStart({
            ok: true,
            generation: { id: 'gen-1', status: 'queued', created_at: 'x' },
        });
        await pending;

        expect(engine.state.value.phase).toBe('active');
        expect(engine.isBlocking.value).toBe(true);
        expect(fake.transport.start).toHaveBeenCalledOnce();
    });

    it('polls while queued, streams, ignores duplicates and ends Completed', async () => {
        const fake = fakeTransport([info('queued'), info('processing')]);
        const tracker = fakeTracker();
        const onFinished = vi.fn();
        const engine = createGenerationEngine(fake.transport, {
            storage: null,
            tracker,
            hooks: { onFinished },
        });

        await engine.start(request);
        expect(tracker.claim).toHaveBeenCalledWith('gen-1', 'queued');
        expect(outputMessage(engine.state.value)).toBe('Waiting…');

        await vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS);
        expect(fake.streams).toHaveLength(0);

        await vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS);
        expect(fake.latest().lastSeq).toBe(0);
        expect(outputMessage(engine.state.value)).toBe('Generating…');

        const { handlers } = fake.latest();

        handlers.event({ type: 'chunk', seq: 1, text: 'Hello ' });
        handlers.event({ type: 'chunk', seq: 1, text: 'Hello ' });
        handlers.event({ type: 'chunk', seq: 2, text: 'world' });
        expect(engine.state.value.text).toBe('Hello world');
        expect(engine.isBlocking.value).toBe(true);

        handlers.event({
            type: 'done',
            seq: 3,
            content_id: 'c-1',
            content_html: '<p>Hello world</p>',
        });

        expect(engine.state.value.phase).toBe('ended');
        expect(engine.state.value.serverStatus).toBe('completed');
        expect(engine.isBlocking.value).toBe(false);
        expect(outputMessage(engine.state.value)).toBe(
            'Saved to your Content History.',
        );
        expect(fake.latest().closed).toBe(true);
        expect(fake.transport.acknowledge).toHaveBeenCalledWith('gen-1');
        expect(tracker.ended).toHaveBeenCalledWith('gen-1');
        expect(onFinished).toHaveBeenCalledWith('completed');
    });

    it('enables Generate again at once when the server rejects the request', async () => {
        const fake = fakeTransport();

        fake.transport.start.mockResolvedValueOnce({
            ok: false,
            kind: 'rejected',
            message: 'Check the form.',
            errors: { prompt: 'Too long.' },
        });

        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });

        await expect(engine.start(request)).resolves.toEqual({
            ok: false,
            message: 'Check the form.',
            errors: { prompt: 'Too long.' },
        });
        expect(engine.state.value.phase).toBe('idle');
        expect(engine.isBlocking.value).toBe(false);
    });

    it('adopts the active generation on 409 generation_active, never a second POST', async () => {
        const fake = fakeTransport();

        fake.transport.start.mockResolvedValueOnce({
            ok: false,
            kind: 'generation_active',
            message: 'A generation is already running.',
            generation: {
                id: 'gen-other',
                status: 'streaming',
                created_at: 'x',
            },
        });

        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });
        const result = await engine.start(request);

        expect(result).toEqual({
            ok: false,
            message: 'A generation is already running.',
            adopted: true,
        });
        expect(engine.state.value.generationId).toBe('gen-other');
        expect(engine.state.value.restored).toBe(true);
        expect(engine.isBlocking.value).toBe(true);
        expect(fake.latest()).toMatchObject({ id: 'gen-other', lastSeq: 0 });
        expect(fake.transport.start).toHaveBeenCalledOnce();
    });

    it('keeps the text of a Failed generation (D-025)', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'Part' });
        fake.latest().handlers.event({
            type: 'error',
            seq: 2,
            code: 'provider_error',
            message: 'x',
        });

        expect(engine.state.value.serverStatus).toBe('failed');
        expect(engine.state.value.text).toBe('Part');
        expect(outputMessage(engine.state.value)).toBe(
            GENERATION_MESSAGES.failed,
        );
        expect(engine.isBlocking.value).toBe(false);
    });
});

describe('browser connection loss (HLD C6.1, D-021, D-028)', () => {
    it('reconnects on the anchored schedule, then Connection Lost; Generate and Cancel stay disabled', async () => {
        const fake = fakeTransport();
        const storage = memoryStorage();
        const engine = await startStreaming(fake, { storage });

        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'Kept' });
        fake.setFallback(networkError);
        const statusCalls = fake.transport.status.mock.calls.length;
        const lossAt = Date.now();

        fake.latest().handlers.lost();

        expect(engine.state.value.connection).toBe('reconnecting');
        expect(outputMessage(engine.state.value)).toBe('Reconnecting…');
        expect(storage.data.get(`${LOSS_STORAGE_PREFIX}gen-1`)).toBe(
            String(lossAt),
        );
        expect(engine.canCancel.value).toBe(false);
        expect(engine.isBlocking.value).toBe(true);

        const attemptsAt: number[] = [];

        fake.transport.status.mockImplementation(async () => {
            attemptsAt.push(Date.now() - lossAt);

            return networkError;
        });

        await vi.advanceTimersByTimeAsync(59_999);
        expect(engine.state.value.connection).toBe('reconnecting');

        await vi.advanceTimersByTimeAsync(1);
        expect(attemptsAt).toEqual([2000, 6000, 14000, 30000, 60000]);
        expect(engine.state.value.connection).toBe('lost');
        expect(outputMessage(engine.state.value)).toBe(
            GENERATION_MESSAGES.connectionLost,
        );
        expect(engine.state.value.text).toBe('Kept');
        expect(engine.state.value.phase).toBe('active');
        expect(engine.isBlocking.value).toBe(true);
        expect(engine.canCancel.value).toBe(false);

        // Connection Lost: a status check every 30 s, never a POST, never Failed.
        await vi.advanceTimersByTimeAsync(30_000);
        expect(attemptsAt.at(-1)).toBe(90_000);
        expect(fake.transport.start).toHaveBeenCalledOnce();
        expect(statusCalls).toBeGreaterThan(0);
        expect(engine.state.value.serverStatus).not.toBe('failed');
    });

    it('recovers with a status check and replays after the last seq', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'A' });
        fake.latest().handlers.event({ type: 'chunk', seq: 2, text: 'B' });
        fake.setFallback(info('streaming'));
        fake.latest().handlers.lost();

        await vi.advanceTimersByTimeAsync(2000);

        expect(engine.state.value.connection).toBe('connected');
        expect(fake.latest()).toMatchObject({ lastSeq: 2, closed: false });
        expect(engine.canCancel.value).toBe(true);

        fake.latest().handlers.event({ type: 'chunk', seq: 2, text: 'B' });
        fake.latest().handlers.event({ type: 'chunk', seq: 3, text: 'C' });
        expect(engine.state.value.text).toBe('ABC');
    });

    it('checks at once on `online` and when the tab becomes visible, and shows the final outcome', async () => {
        const win = new EventTarget();
        const doc = Object.assign(new EventTarget(), {
            visibilityState: 'visible',
        });

        vi.stubGlobal('window', win);
        vi.stubGlobal('document', doc);

        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'A' });
        fake.setFallback(networkError);
        fake.latest().handlers.lost();
        await vi.advanceTimersByTimeAsync(60_000);
        expect(engine.state.value.connection).toBe('lost');

        const calls = fake.transport.status.mock.calls.length;

        win.dispatchEvent(new Event('online'));
        await vi.advanceTimersByTimeAsync(0);
        expect(fake.transport.status.mock.calls.length).toBe(calls + 1);

        fake.setFallback(info('completed'));
        doc.dispatchEvent(new Event('visibilitychange'));
        await vi.advanceTimersByTimeAsync(0);

        expect(engine.state.value.connection).toBe('connected');
        // A final status: the stream delivers its final event after lastSeq.
        expect(fake.latest().lastSeq).toBe(1);
        expect(engine.isBlocking.value).toBe(true);

        fake.latest().handlers.event({
            type: 'done',
            seq: 2,
            content_id: 'c',
            content_html: '<p>A</p>',
        });
        expect(engine.state.value.serverStatus).toBe('completed');
        expect(engine.isBlocking.value).toBe(false);
        expect(fake.transport.start).toHaveBeenCalledOnce();
    });

    it('continues the original deadline after a refresh (loss time in sessionStorage)', async () => {
        const fake = fakeTransport();
        const lossAt = Date.now() - 20_000;
        const storage = memoryStorage({
            [`${LOSS_STORAGE_PREFIX}gen-7`]: String(lossAt),
        });
        const attemptsAt: number[] = [];

        fake.transport.status.mockImplementation(async () => {
            attemptsAt.push(Date.now() - lossAt);

            return networkError;
        });

        const engine = createGenerationEngine(fake.transport, { storage });

        engine.resume({ id: 'gen-7', status: 'streaming' });
        expect(engine.state.value.connection).toBe('reconnecting');

        await vi.advanceTimersByTimeAsync(40_000);

        // One attempt at load, then the remaining times (+30, +60 s).
        expect(attemptsAt).toEqual([20_000, 30_000, 60_000]);
        expect(engine.state.value.connection).toBe('lost');
        expect(fake.streams).toHaveLength(0);
    });

    it('treats a failed poll while queued as a lost connection, not Failed', async () => {
        const fake = fakeTransport([networkError]);
        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });

        await engine.start(request);
        await vi.advanceTimersByTimeAsync(POLL_INTERVAL_MS);

        expect(engine.state.value.connection).toBe('reconnecting');
        expect(engine.state.value.serverStatus).toBe('queued');
        expect(engine.isBlocking.value).toBe(true);
    });

    it('reopens at once on the server rollover hint (not a loss)', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'A' });
        fake.latest().handlers.rollover();

        expect(engine.state.value.connection).toBe('connected');
        expect(fake.latest()).toMatchObject({ lastSeq: 1, closed: false });
        expect(fake.streams).toHaveLength(2);
    });

    it('clears the box and stops tracking on 404', async () => {
        const fake = fakeTransport();
        const tracker = fakeTracker();
        const engine = await startStreaming(fake, { tracker });

        fake.latest().handlers.gone();

        expect(engine.state.value.phase).toBe('idle');
        expect(engine.state.value.text).toBe('');
        expect(tracker.ended).toHaveBeenCalledWith('gen-1');
    });
});

describe('cancel (D-028 final)', () => {
    it('cancels a queued generation without a dialog and releases the credit', async () => {
        const fake = fakeTransport();
        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });

        await engine.start(request);
        expect(engine.canCancel.value).toBe(true);

        await expect(engine.cancel()).resolves.toEqual({ ok: true });

        expect(fake.transport.cancel).toHaveBeenCalledWith('gen-1', {
            acceptCharge: false,
        });
        expect(engine.confirmOpen.value).toBe(false);
        expect(engine.state.value.serverStatus).toBe('cancelled');
        expect(outputMessage(engine.state.value)).toBe(
            'Generation cancelled. No credit was used.',
        );
        expect(engine.isBlocking.value).toBe(false);
        // The server acknowledges a cancel itself.
        expect(fake.transport.acknowledge).not.toHaveBeenCalled();
    });

    it('cancels while processing (before any accepted chunk) without a dialog', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        expect(engine.state.value.serverStatus).toBe('processing');
        await engine.cancel();

        expect(engine.state.value.cancelCredit).toBe('released');
        expect(engine.confirmOpen.value).toBe(false);
    });

    it('opens the dialog on 409 output_started; Keep generating changes nothing; confirm resends with accept_charge', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        fake.latest().handlers.event({
            type: 'chunk',
            seq: 1,
            text: 'Partial',
        });
        fake.queueCancel(
            { ok: false, kind: 'output_started', message: 'started' },
            { ok: false, kind: 'output_started', message: 'started' },
            { ok: true, credit: 'charged' },
        );

        await expect(engine.cancel()).resolves.toEqual({
            ok: false,
            confirm: true,
        });
        expect(engine.confirmOpen.value).toBe(true);
        expect(engine.state.value.phase).toBe('active');

        engine.keepGenerating();
        expect(engine.confirmOpen.value).toBe(false);
        expect(fake.transport.cancel).toHaveBeenCalledTimes(1);
        fake.latest().handlers.event({ type: 'chunk', seq: 2, text: ' text' });

        await engine.cancel();
        expect(engine.canConfirmCancel.value).toBe(true);
        await expect(engine.confirmCancel()).resolves.toEqual({ ok: true });

        expect(fake.transport.cancel.mock.calls.map((call) => call[1])).toEqual(
            [
                { acceptCharge: false },
                { acceptCharge: false },
                { acceptCharge: true },
            ],
        );
        expect(engine.confirmOpen.value).toBe(false);
        expect(engine.state.value.cancelCredit).toBe('charged');
        // The partial text stays visible in the current view (D-028 F).
        expect(engine.state.value.text).toBe('Partial text');
        expect(outputMessage(engine.state.value)).toBe(
            GENERATION_MESSAGES.cancelledCharged,
        );
        expect(fake.latest().closed).toBe(true);
    });

    it('follows the server when the first chunk won the race (no text received yet)', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        // The page still shows "Generating…"; the server accepted output first.
        fake.queueCancel({
            ok: false,
            kind: 'output_started',
            message: 'started',
        });
        await engine.cancel();

        expect(engine.state.value.text).toBe('');
        expect(engine.confirmOpen.value).toBe(true);
        expect(engine.state.value.cancelCredit).toBeNull();
    });

    it('shows the final outcome on 409 already_ended', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'Done' });
        fake.queueCancel({
            ok: false,
            kind: 'already_ended',
            message: 'ended',
            status: 'completed',
        });

        await expect(engine.cancel()).resolves.toEqual({ ok: true });
        expect(fake.latest().lastSeq).toBe(1);

        fake.latest().handlers.event({
            type: 'done',
            seq: 2,
            content_id: 'c',
            content_html: '<p>Done</p>',
        });
        expect(engine.state.value.serverStatus).toBe('completed');
    });

    it('is disabled while reconnecting, in Connection Lost and while a cancel is in flight', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        let resolveCancel: (value: GenerationCancelResult) => void = () =>
            undefined;

        fake.transport.cancel.mockImplementationOnce(
            () => new Promise((resolve) => (resolveCancel = resolve)),
        );
        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'A' });

        const pending = engine.cancel();

        expect(engine.cancelling.value).toBe(true);
        expect(engine.canCancel.value).toBe(false);
        resolveCancel({ ok: false, kind: 'output_started', message: 's' });
        await pending;

        // The connection drops while the dialog is open: confirm is disabled.
        fake.setFallback(networkError);
        fake.latest().handlers.lost();
        expect(engine.canCancel.value).toBe(false);
        expect(engine.canConfirmCancel.value).toBe(false);
        await expect(engine.confirmCancel()).resolves.toMatchObject({
            ok: false,
        });
        expect(fake.transport.cancel).toHaveBeenCalledTimes(1);

        await vi.advanceTimersByTimeAsync(60_000);
        expect(engine.state.value.connection).toBe('lost');
        expect(engine.canCancel.value).toBe(false);
    });

    it('closes the dialog when the generation ends meanwhile', async () => {
        const fake = fakeTransport();
        const engine = await startStreaming(fake);

        fake.latest().handlers.event({ type: 'chunk', seq: 1, text: 'A' });
        fake.queueCancel({ ok: false, kind: 'output_started', message: 's' });
        await engine.cancel();
        fake.latest().handlers.event({
            type: 'incomplete',
            seq: 2,
            reason: 'max_tokens',
        });

        expect(engine.confirmOpen.value).toBe(false);
        expect(engine.state.value.serverStatus).toBe('incomplete');
    });

    it('never restores a cancelled (or other ended) owner after a refresh', () => {
        const fake = fakeTransport();
        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });

        engine.resume({ id: 'gen-1', status: 'cancelled' });

        expect(engine.state.value.phase).toBe('idle');
        expect(fake.streams).toHaveLength(0);
        expect(fake.transport.status).not.toHaveBeenCalled();
    });

    it('uses the exact dialog copy', () => {
        expect(CANCEL_DIALOG).toEqual({
            title: 'Cancel this generation?',
            body: "Output has started. Your credit won't be refunded, and partial text won't be saved.",
            keep: 'Keep generating',
            confirm: 'Cancel Generation',
        });
    });
});

describe('resume, reset and disposal', () => {
    it('resumes a processing owner by full replay from seq 0, typed as restored', () => {
        const fake = fakeTransport();
        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });

        engine.resume({ id: 'gen-5', status: 'processing' });

        expect(engine.state.value.restored).toBe(true);
        expect(fake.latest()).toMatchObject({ id: 'gen-5', lastSeq: 0 });
        expect(fake.transport.start).not.toHaveBeenCalled();
    });

    it('ignores a second resume of the same id', () => {
        const fake = fakeTransport();
        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });

        engine.resume({ id: 'gen-5', status: 'queued' });
        engine.resume({ id: 'gen-5', status: 'queued' });

        expect(engine.state.value.generationId).toBe('gen-5');
        expect(fake.transport.status).not.toHaveBeenCalled();
    });

    it('resets only after the end, then a new generation can start', async () => {
        const fake = fakeTransport();
        const engine = createGenerationEngine(fake.transport, {
            storage: null,
        });

        await engine.start(request);
        engine.reset();
        expect(engine.state.value.phase).toBe('active');

        await engine.cancel();
        engine.reset();
        expect(engine.state.value.phase).toBe('idle');
        expect(engine.state.value.text).toBe('');
    });

    it('stops everything on scope dispose and hands a running generation to the tracker', async () => {
        const fake = fakeTransport();
        const tracker = fakeTracker();
        const scope = effectScope();
        const engine = scope.run(() =>
            useGenerationEngine(fake.transport, { storage: null, tracker }),
        )!;

        await engine.start(request);
        scope.stop();
        await vi.advanceTimersByTimeAsync(10 * POLL_INTERVAL_MS);

        expect(fake.transport.status).not.toHaveBeenCalled();
        expect(tracker.release).toHaveBeenCalledWith('gen-1');
    });
});
