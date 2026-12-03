import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    ADMIN_POLL_MS,
    createAdminPolling,
} from '@/composables/useAdminPolling';

function setup() {
    let listener: () => void = () => {};
    const page = {
        visibilityState: 'visible' as DocumentVisibilityState,
        addEventListener: (_: string, callback: unknown) => {
            listener = callback as () => void;
        },
        removeEventListener: () => {
            listener = () => {};
        },
    };
    const refresh = vi.fn();
    const polling = createAdminPolling(refresh, page);
    const show = (state: DocumentVisibilityState) => {
        page.visibilityState = state;
        listener();
    };

    polling.start();

    return { polling, refresh, show };
}

describe('admin polling (HLD A7)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('refreshes every 15 seconds', () => {
        const { refresh } = setup();

        vi.advanceTimersByTime(ADMIN_POLL_MS * 2);

        expect(refresh).toHaveBeenCalledTimes(2);
    });

    it('pauses while hidden and refreshes at once when visible again', () => {
        const { refresh, show } = setup();

        show('hidden');
        vi.advanceTimersByTime(ADMIN_POLL_MS * 4);
        expect(refresh).not.toHaveBeenCalled();

        show('visible');
        expect(refresh).toHaveBeenCalledTimes(1);
        vi.advanceTimersByTime(ADMIN_POLL_MS);
        expect(refresh).toHaveBeenCalledTimes(2);
    });

    it('stops on unmount', () => {
        const { polling, refresh } = setup();

        polling.stop();
        vi.advanceTimersByTime(ADMIN_POLL_MS * 2);

        expect(refresh).not.toHaveBeenCalled();
    });
});
