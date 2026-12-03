import type { Ref } from 'vue';
import { onMounted, ref } from 'vue';

export type ViewMode = 'list' | 'card';

const key = (page: string) => `admin-view:${page}`;

/** The saved choice, or "list" when there is none or storage is blocked. */
export function readViewMode(page: string): ViewMode {
    try {
        return window.localStorage.getItem(key(page)) === 'card'
            ? 'card'
            : 'list';
    } catch {
        return 'list';
    }
}

export function writeViewMode(page: string, mode: ViewMode): void {
    try {
        window.localStorage.setItem(key(page), mode);
    } catch {
        // Not remembered (private window); the page still switches.
    }
}

/**
 * List or card view of an admin page, remembered in this browser, one choice
 * per page. Read after mount so server and browser render the same first.
 */
export function useViewMode(page: string): {
    view: Ref<ViewMode>;
    setView: (mode: ViewMode) => void;
} {
    const view = ref<ViewMode>('list');

    onMounted(() => (view.value = readViewMode(page)));

    return {
        view,
        setView(mode) {
            view.value = mode;
            writeViewMode(page, mode);
        },
    };
}
