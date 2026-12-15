import type { ComputedRef } from 'vue';
import { computed, shallowRef } from 'vue';
import { toast } from 'vue-sonner';
import type { GenerationTransport } from '@/composables/actions/generation';
import { useGenerationTransport } from '@/composables/actions/generation';
import {
    GENERATION_NOTICE_TOASTS,
    isActiveServerStatus,
} from '@/lib/generationState';
import type {
    ActiveGenerationStatus,
    GenerationNotice,
    GenerationStatus,
    GenerationTracking,
} from '@/types';

/**
 * App-level generation tracker (HLD C6.3, C6.4; D-024 as simplified by
 * D-028). It lives for the whole browser tab (module state), so it survives
 * Inertia navigation, and follows the user's single active generation by id:
 *
 * - While an Output Box engine has **claimed** the generation (Generate page,
 *   Dashboard Quick Generate), the engine follows it (stream, Cancel); the
 *   tracker only knows it is active, so Generate is blocked everywhere.
 * - Released (the user left for a page without an Output Box): a background
 *   record followed by status checks only, every 10 s (tab visible) or 30 s
 *   (hidden). No stream, no text, **no Cancel** (C6.4).
 * - A background outcome and every unacknowledged notice from the shared
 *   `generationTracking` prop go through acknowledge-then-toast: the toast is
 *   shown only when the server says this request acknowledged it first, so
 *   it appears once across tabs and visits. Cancelled has no toast.
 */

export const BACKGROUND_VISIBLE_INTERVAL_MS = 10000;
export const BACKGROUND_HIDDEN_INTERVAL_MS = 30000;

/** What an Output Box engine tells the tracker. */
export type GenerationTrackerLink = {
    claim(id: string, status: GenerationStatus): void;
    release(id: string): void;
    /** The engine applied a final status (shown in the panel, no toast). */
    ended(id: string): void;
};

export type GenerationTracker = GenerationTrackerLink & {
    /** The user's active generation as far as this tab knows, or null. */
    active: ComputedRef<{ id: string; status: ActiveGenerationStatus } | null>;
    /** True once this tab has seen the generation end (stale props never revive it). */
    hasEnded(id: string): boolean;
    /**
     * Calls `listener` when the background loop learns that a generation it
     * followed (not one an Output Box showed) reached a final status; the
     * Dashboard refreshes its stats and Recent Content (HLD C6.3). Returns
     * the unsubscribe function.
     */
    onBackgroundEnd(listener: (status: GenerationStatus) => void): () => void;
    /** Merges the shared `generationTracking` prop of the current page visit. */
    sync(tracking: GenerationTracking | null | undefined): void;
    /** Starts the background loop (the shell component, reference counted). */
    connect(): () => void;
    /** Test helper: forget everything and stop. */
    reset(): void;
};

export type GenerationTrackerDeps = {
    transport: GenerationTransport;
    notify(notice: Omit<GenerationNotice, 'ended_at'>): void;
    isHidden?: () => boolean;
};

type TrackedRecord = {
    id: string;
    status: ActiveGenerationStatus;
    claimed: boolean;
};

export function createGenerationTracker(
    deps: GenerationTrackerDeps,
): GenerationTracker {
    const records = shallowRef<Map<string, TrackedRecord>>(new Map());
    const endedIds = new Set<string>();
    /** Outcomes acknowledged (or being acknowledged) by this tab. */
    const acknowledged = new Set<string>();
    const pendingNotices = new Map<
        string,
        Omit<GenerationNotice, 'ended_at'>
    >();
    const endListeners = new Set<(status: GenerationStatus) => void>();
    let connections = 0;
    let timer: ReturnType<typeof setTimeout> | null = null;
    let ticking = false;

    const isHidden =
        deps.isHidden ??
        (() =>
            typeof document !== 'undefined' &&
            document.visibilityState === 'hidden');

    function update(mutate: (map: Map<string, TrackedRecord>) => void): void {
        const next = new Map(records.value);

        mutate(next);
        records.value = next;
    }

    const active = computed(() => {
        for (const record of records.value.values()) {
            return { id: record.id, status: record.status };
        }

        return null;
    });

    function upsert(
        id: string,
        status: GenerationStatus,
        claimed: boolean | null,
    ): void {
        if (endedIds.has(id) || !isActiveServerStatus(status)) {
            return;
        }

        update((map) => {
            const existing = map.get(id);

            // One active generation per user (D-028): a newer one replaces any other.
            for (const key of map.keys()) {
                if (key !== id) {
                    map.delete(key);
                }
            }

            map.set(id, {
                id,
                status: status as ActiveGenerationStatus,
                claimed: claimed ?? existing?.claimed ?? false,
            });
        });
    }

    function forget(id: string): void {
        endedIds.add(id);
        update((map) => map.delete(id));
    }

    async function acknowledgeThenToast(
        notice: Omit<GenerationNotice, 'ended_at'>,
    ): Promise<void> {
        if (acknowledged.has(notice.id)) {
            return;
        }

        acknowledged.add(notice.id);
        pendingNotices.delete(notice.id);

        const result = await deps.transport.acknowledge(notice.id);

        if (result.ok) {
            if (result.first) {
                deps.notify(notice);
            }

            return;
        }

        if (result.kind === 'network') {
            // Retried on the next tick: a toast may come late, never twice.
            acknowledged.delete(notice.id);
            pendingNotices.set(notice.id, notice);
        }
    }

    async function tick(): Promise<void> {
        if (ticking) {
            return;
        }

        ticking = true;

        try {
            for (const notice of pendingNotices.values()) {
                await acknowledgeThenToast(notice);
            }

            for (const record of records.value.values()) {
                if (record.claimed) {
                    continue;
                }

                const result = await deps.transport.status(record.id);

                if (!result.ok) {
                    if (result.kind === 'not_found') {
                        forget(record.id);
                    }

                    continue;
                }

                const status = result.info.status;

                if (isActiveServerStatus(status)) {
                    upsert(record.id, status, null);
                    continue;
                }

                forget(record.id);

                for (const listener of endListeners) {
                    listener(status);
                }

                if (status !== 'cancelled') {
                    await acknowledgeThenToast({
                        id: record.id,
                        status,
                        content_id: result.info.content_id,
                        failure_message: result.info.failure_message,
                    });
                }
            }
        } finally {
            ticking = false;
        }
    }

    function schedule(): void {
        if (timer !== null || connections === 0) {
            return;
        }

        timer = setTimeout(
            () => {
                timer = null;
                void tick().finally(schedule);
            },
            isHidden()
                ? BACKGROUND_HIDDEN_INTERVAL_MS
                : BACKGROUND_VISIBLE_INTERVAL_MS,
        );
    }

    function stop(): void {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    return {
        active,
        hasEnded: (id) => endedIds.has(id),
        claim(id, status) {
            upsert(id, status, true);
        },
        release(id) {
            const record = records.value.get(id);

            if (record) {
                update((map) => map.set(id, { ...record, claimed: false }));
            }
        },
        ended(id) {
            acknowledged.add(id);
            pendingNotices.delete(id);
            forget(id);
        },
        onBackgroundEnd(listener) {
            endListeners.add(listener);

            return () => {
                endListeners.delete(listener);
            };
        },
        sync(tracking) {
            if (!tracking) {
                return;
            }

            if (tracking.active) {
                upsert(tracking.active.id, tracking.active.status, null);
            }

            for (const notice of tracking.notices) {
                if (!acknowledged.has(notice.id)) {
                    forget(notice.id);
                    void acknowledgeThenToast(notice);
                }
            }
        },
        connect() {
            connections++;
            schedule();

            return () => {
                connections = Math.max(0, connections - 1);

                if (connections === 0) {
                    stop();
                }
            };
        },
        reset() {
            stop();
            connections = 0;
            records.value = new Map();
            endedIds.clear();
            acknowledged.clear();
            pendingNotices.clear();
            endListeners.clear();
        },
    };
}

let singleton: GenerationTracker | null = null;
let openContent: (contentId: string) => (() => void) | null = () => null;

/** The shell component tells the tracker how to open saved content (preview-aware links). */
export function setGenerationContentOpener(
    opener: (contentId: string) => (() => void) | null,
): void {
    openContent = opener;
}

/** Outcome-specific toasts of the HLD A6 U2 message table (D-027 Q3). */
export function showGenerationNotice(
    notice: Omit<GenerationNotice, 'ended_at'>,
): void {
    switch (notice.status) {
        case 'completed': {
            const open =
                notice.content_id !== null
                    ? openContent(notice.content_id)
                    : null;

            toast.success(GENERATION_NOTICE_TOASTS.completed, {
                action: open ? { label: 'Open', onClick: open } : undefined,
            });
            break;
        }
        case 'failed':
            toast.error(
                [GENERATION_NOTICE_TOASTS.failed, notice.failure_message]
                    .filter(Boolean)
                    .join(' '),
            );
            break;
        case 'incomplete':
            toast.warning(GENERATION_NOTICE_TOASTS.incomplete);
            break;
        case 'expired':
            toast.warning(GENERATION_NOTICE_TOASTS.expired);
            break;
    }
}

/** The tab-wide tracker over the registered transport. */
export function generationTracker(): GenerationTracker {
    singleton ??= createGenerationTracker({
        transport: useGenerationTransport(),
        notify: showGenerationNotice,
    });

    return singleton;
}
