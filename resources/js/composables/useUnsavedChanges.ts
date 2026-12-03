import type { PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import type { Ref } from 'vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/** What the open dialog is asking about: leaving the page, or a new generation. */
export type UnsavedReason = 'leave' | 'generate' | 'edit';

/**
 * "Leave without saving?" (HLD G-28, B4.2): while `dirty`, leaving the page
 * (an Inertia page visit, a reload or closing the tab) asks first; leaving
 * discards the unsaved edits. `confirm` asks before an in-page action that
 * would drop the edits (starting a new generation) and resolves true when the
 * user discards them. Background requests (partial reloads, prefetch, async
 * visits) never ask. Browser back/forward can't be stopped (Inertia
 * limitation), so those leave without asking.
 */
export function useUnsavedChanges(dirty: Ref<boolean>): {
    confirmOpen: Ref<boolean>;
    reason: Ref<UnsavedReason>;
    confirm: (reason?: 'generate' | 'edit') => Promise<boolean>;
    stay: () => void;
    leave: () => void;
} {
    const confirmOpen = ref(false);
    const reason = ref<UnsavedReason>('leave');
    let pendingVisit: PendingVisit | null = null;
    let pendingResolve: ((discard: boolean) => void) | null = null;
    let allowNext = false;

    /** Settles a pending `confirm` (a newer question answers the older one "stay"). */
    function settle(discard: boolean): void {
        const resolve = pendingResolve;

        pendingResolve = null;
        resolve?.(discard);
    }

    function isPageVisit(visit: PendingVisit): boolean {
        return !visit.prefetch && !visit.async && visit.only.length === 0;
    }

    function onBeforeUnload(event: BeforeUnloadEvent): void {
        if (dirty.value) {
            event.preventDefault();
        }
    }

    let removeBefore: (() => void) | null = null;

    onMounted(() => {
        removeBefore = router.on('before', (event) => {
            const visit = event.detail.visit;

            if (allowNext || !dirty.value || !isPageVisit(visit)) {
                allowNext = false;

                return;
            }

            settle(false);
            pendingVisit = visit;
            reason.value = 'leave';
            confirmOpen.value = true;

            return false;
        });
        window.addEventListener('beforeunload', onBeforeUnload);
    });

    onBeforeUnmount(() => {
        settle(false);
        removeBefore?.();
        window.removeEventListener('beforeunload', onBeforeUnload);
    });

    function confirm(why: 'generate' | 'edit' = 'generate'): Promise<boolean> {
        if (!dirty.value) {
            return Promise.resolve(true);
        }

        settle(false);
        pendingVisit = null;
        reason.value = why;
        confirmOpen.value = true;

        return new Promise((resolve) => {
            pendingResolve = resolve;
        });
    }

    function stay(): void {
        pendingVisit = null;
        settle(false);
        confirmOpen.value = false;
    }

    function leave(): void {
        const visit = pendingVisit;
        const resolve = pendingResolve;

        pendingVisit = null;
        pendingResolve = null;
        confirmOpen.value = false;
        dirty.value = false;

        if (resolve) {
            resolve(true);

            return;
        }

        if (visit) {
            allowNext = true;
            router.visit(visit.url, {
                method: visit.method,
                data: visit.data,
                replace: visit.replace,
                preserveScroll: visit.preserveScroll,
                preserveState: visit.preserveState,
            });
        }
    }

    return { confirmOpen, reason, confirm, stay, leave };
}
