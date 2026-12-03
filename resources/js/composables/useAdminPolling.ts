import { onBeforeUnmount, onMounted } from 'vue';

export const ADMIN_POLL_MS = 15_000;

/**
 * Live admin widgets (HLD A7, C1): calls `refresh` every 15 s; polling stops
 * while the tab is hidden, and becoming visible refreshes at once and resumes.
 * Returns the start and stop used on mount and unmount (also for tests).
 */
export function createAdminPolling(
    refresh: () => void,
    page: Pick<
        Document,
        'visibilityState' | 'addEventListener' | 'removeEventListener'
    >,
    interval: number = ADMIN_POLL_MS,
): { start: () => void; stop: () => void } {
    let timer: ReturnType<typeof setInterval> | null = null;

    function pause(): void {
        if (timer !== null) {
            clearInterval(timer);
            timer = null;
        }
    }

    function resume(): void {
        pause();
        timer = setInterval(refresh, interval);
    }

    function onVisibility(): void {
        if (page.visibilityState === 'hidden') {
            pause();

            return;
        }

        refresh();
        resume();
    }

    return {
        start() {
            page.addEventListener('visibilitychange', onVisibility);

            if (page.visibilityState !== 'hidden') {
                resume();
            }
        },
        stop() {
            pause();
            page.removeEventListener('visibilitychange', onVisibility);
        },
    };
}

export function useAdminPolling(refresh: () => void): void {
    let polling: ReturnType<typeof createAdminPolling> | null = null;

    onMounted(() => {
        polling = createAdminPolling(refresh, document);
        polling.start();
    });

    onBeforeUnmount(() => polling?.stop());
}
