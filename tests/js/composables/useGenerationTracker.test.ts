import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { toast } from 'vue-sonner';
import type {
    GenerationStatusResult,
    GenerationTransport,
} from '@/composables/actions/generation';
import {
    BACKGROUND_HIDDEN_INTERVAL_MS,
    BACKGROUND_VISIBLE_INTERVAL_MS,
    createGenerationTracker,
    showGenerationNotice,
} from '@/composables/useGenerationTracker';
import type { GenerationStatus } from '@/types';

function status(id: string, value: GenerationStatus): GenerationStatusResult {
    return {
        ok: true,
        info: {
            id,
            status: value,
            ended_at: null,
            replay_available: true,
            content_id: value === 'completed' ? 'content-1' : null,
            failure_code: null,
            failure_message: null,
        },
    };
}

function setup(options: { hidden?: boolean; first?: boolean } = {}) {
    let current: GenerationStatusResult = status('gen-1', 'streaming');
    const transport = {
        start: vi.fn<GenerationTransport['start']>(),
        status: vi.fn<GenerationTransport['status']>(async () => current),
        cancel: vi.fn<GenerationTransport['cancel']>(),
        acknowledge: vi.fn<GenerationTransport['acknowledge']>(async () => ({
            ok: true as const,
            first: options.first ?? true,
        })),
        stream: vi.fn<GenerationTransport['stream']>(),
    };
    const notify = vi.fn();
    const tracker = createGenerationTracker({
        transport,
        notify,
        isHidden: () => options.hidden ?? false,
    });

    return {
        tracker,
        transport,
        notify,
        setStatus: (result: GenerationStatusResult) => {
            current = result;
        },
    };
}

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

describe('generation tracker (HLD C6.3, C6.4)', () => {
    it('knows the active generation from the shared prop and blocks it after it ended', () => {
        const { tracker } = setup();

        tracker.sync({
            active: { id: 'gen-1', status: 'queued', created_at: 'x' },
            notices: [],
        });
        expect(tracker.active.value).toEqual({ id: 'gen-1', status: 'queued' });

        tracker.ended('gen-1');
        tracker.sync({
            active: { id: 'gen-1', status: 'queued', created_at: 'x' },
            notices: [],
        });
        expect(tracker.active.value).toBeNull();
        expect(tracker.hasEnded('gen-1')).toBe(true);
    });

    it('does not poll a generation claimed by an Output Box', async () => {
        const { tracker, transport } = setup();

        tracker.claim('gen-1', 'streaming');
        tracker.connect();
        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS * 3);

        expect(transport.status).not.toHaveBeenCalled();
    });

    it('follows a released generation every 10 s and toasts its outcome once', async () => {
        const { tracker, transport, notify, setStatus } = setup();

        tracker.claim('gen-1', 'streaming');
        tracker.release('gen-1');
        tracker.connect();

        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS);
        expect(transport.status).toHaveBeenCalledTimes(1);
        expect(notify).not.toHaveBeenCalled();

        setStatus(status('gen-1', 'completed'));
        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS);

        expect(transport.acknowledge).toHaveBeenCalledWith('gen-1');
        expect(notify).toHaveBeenCalledWith({
            id: 'gen-1',
            status: 'completed',
            content_id: 'content-1',
            failure_message: null,
        });
        expect(tracker.active.value).toBeNull();

        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS * 3);
        expect(notify).toHaveBeenCalledOnce();
    });

    it('tells listeners once when a background generation ends, also for a cancel', async () => {
        const { tracker, setStatus } = setup();
        const listener = vi.fn();
        const unsubscribe = tracker.onBackgroundEnd(listener);

        tracker.claim('gen-1', 'streaming');
        tracker.release('gen-1');
        tracker.connect();
        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS);
        expect(listener).not.toHaveBeenCalled();

        setStatus(status('gen-1', 'cancelled'));
        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS * 3);
        expect(listener).toHaveBeenCalledOnce();
        expect(listener).toHaveBeenCalledWith('cancelled');

        unsubscribe();
        tracker.sync({
            active: { id: 'gen-2', status: 'queued', created_at: 'x' },
            notices: [],
        });
        setStatus(status('gen-2', 'completed'));
        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS);
        expect(listener).toHaveBeenCalledOnce();
    });

    it('does not tell listeners about an Output Box generation ending', () => {
        const { tracker } = setup();
        const listener = vi.fn();

        tracker.onBackgroundEnd(listener);
        tracker.claim('gen-1', 'streaming');
        tracker.ended('gen-1');
        expect(listener).not.toHaveBeenCalled();
    });

    it('checks every 30 s while the tab is hidden', async () => {
        const { tracker, transport } = setup({ hidden: true });

        tracker.sync({
            active: { id: 'gen-1', status: 'streaming', created_at: 'x' },
            notices: [],
        });
        tracker.connect();

        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS);
        expect(transport.status).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(
            BACKGROUND_HIDDEN_INTERVAL_MS - BACKGROUND_VISIBLE_INTERVAL_MS,
        );
        expect(transport.status).toHaveBeenCalledOnce();
    });

    it('shows no toast when another tab acknowledged first, and none for a cancel', async () => {
        const first = setup({ first: false });

        first.tracker.sync({
            active: null,
            notices: [
                {
                    id: 'gen-2',
                    status: 'failed',
                    ended_at: 'x',
                    content_id: null,
                    failure_message: null,
                },
            ],
        });
        await vi.advanceTimersByTimeAsync(0);
        expect(first.transport.acknowledge).toHaveBeenCalledWith('gen-2');
        expect(first.notify).not.toHaveBeenCalled();

        const second = setup();

        second.tracker.sync({
            active: { id: 'gen-1', status: 'streaming', created_at: 'x' },
            notices: [],
        });
        second.setStatus(status('gen-1', 'cancelled'));
        second.tracker.connect();
        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS);

        expect(second.notify).not.toHaveBeenCalled();
        expect(second.tracker.active.value).toBeNull();
    });

    it('announces an unseen notice once, also across later page visits', async () => {
        const { tracker, notify, transport } = setup();
        const tracking = {
            active: null,
            notices: [
                {
                    id: 'gen-3',
                    status: 'expired' as const,
                    ended_at: 'x',
                    content_id: null,
                    failure_message: null,
                },
            ],
        };

        tracker.sync(tracking);
        tracker.sync(tracking);
        await vi.advanceTimersByTimeAsync(0);

        expect(transport.acknowledge).toHaveBeenCalledOnce();
        expect(notify).toHaveBeenCalledOnce();
    });

    it('retries a failed acknowledge later instead of toasting twice', async () => {
        const { tracker, notify, transport } = setup();

        transport.acknowledge.mockResolvedValueOnce({
            ok: false,
            kind: 'network',
            message: 'offline',
        });
        tracker.connect();
        tracker.sync({
            active: null,
            notices: [
                {
                    id: 'gen-4',
                    status: 'incomplete',
                    ended_at: 'x',
                    content_id: null,
                    failure_message: null,
                },
            ],
        });
        await vi.advanceTimersByTimeAsync(0);
        expect(notify).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(BACKGROUND_VISIBLE_INTERVAL_MS);
        expect(transport.acknowledge).toHaveBeenCalledTimes(2);
        expect(notify).toHaveBeenCalledOnce();
    });
});

it('the toast of a failed background generation says why it failed (D-072)', () => {
    const error = vi.spyOn(toast, 'error').mockReturnValue(1);

    showGenerationNotice({
        id: 'gen-5',
        status: 'failed',
        content_id: null,
        failure_message: 'The AI model took too long to answer.',
    });

    expect(error).toHaveBeenCalledWith(
        "Your earlier generation didn't finish. The AI model took too long to answer.",
    );
    error.mockRestore();
});
