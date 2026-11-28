import type { ComputedRef } from 'vue';
import { computed, onMounted, onScopeDispose, shallowRef, watch } from 'vue';
import type { RevealState } from '@/lib/typingReveal';
import {
    TYPING_LIVE_CATCH_UP_MS,
    TYPING_RESTORE_CATCH_UP_MS,
    initialReveal,
    revealAll,
    revealArrival,
    revealFrame,
} from '@/lib/typingReveal';

/**
 * Typing effect for the Output Box (HLD C6.2, D-027 Q6). `text` is the
 * engine's received text (grows only by appending for one `key`); `shown`
 * is the revealed part. A restored backlog types out within 3 s, live text
 * stays within 0.5 s; reduced motion shows everything at once. Only drawing
 * is affected: status, credits and buttons follow the engine, never this.
 */
export function useTypingReveal(source: {
    text: () => string;
    /** The record the text belongs to; a new key drops the buffer. */
    key: () => string | null;
    /** A record restored after a refresh / navigation back (3 s catch-up). */
    restored: () => boolean;
}): { shown: ComputedRef<string>; caughtUp: ComputedRef<boolean> } {
    const reveal = shallowRef<RevealState>(initialReveal());
    let reducedMotion = false;
    let caughtUpOnce = false;
    let frame: number | null = null;
    let lastFrameAt: number | null = null;

    const hasFrames = (): boolean =>
        typeof window !== 'undefined' &&
        typeof window.requestAnimationFrame === 'function';

    function stopFrames(): void {
        if (frame !== null && hasFrames()) {
            window.cancelAnimationFrame(frame);
        }

        frame = null;
        lastFrameAt = null;
    }

    function step(at: number): void {
        frame = null;

        const dt = lastFrameAt === null ? 16 : at - lastFrameAt;

        lastFrameAt = at;
        reveal.value = revealFrame(reveal.value, source.text(), at, dt);

        if (reveal.value.cursor < reveal.value.received) {
            frame = window.requestAnimationFrame(step);
        } else {
            caughtUpOnce = true;
            lastFrameAt = null;
        }
    }

    function arrive(text: string): void {
        if (reducedMotion || !hasFrames()) {
            reveal.value = revealAll({
                ...reveal.value,
                received: text.length,
            });

            return;
        }

        const catchUp =
            source.restored() && !caughtUpOnce
                ? TYPING_RESTORE_CATCH_UP_MS
                : TYPING_LIVE_CATCH_UP_MS;

        reveal.value = revealArrival(
            reveal.value,
            text.length,
            performance.now(),
            catchUp,
        );

        if (frame === null) {
            frame = window.requestAnimationFrame(step);
        }
    }

    watch(source.key, () => {
        stopFrames();
        caughtUpOnce = false;
        reveal.value = initialReveal();
        arrive(source.text());
    });

    watch(source.text, (text) => {
        if (text.length < reveal.value.received) {
            // Not an append (should not happen for one key): start over.
            stopFrames();
            reveal.value = initialReveal();
        }

        arrive(text);
    });

    onMounted(() => {
        reducedMotion =
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        arrive(source.text());
    });

    onScopeDispose(stopFrames);

    const shown = computed(() => source.text().slice(0, reveal.value.cursor));
    const caughtUp = computed(
        () => reveal.value.cursor >= source.text().length,
    );

    return { shown, caughtUp };
}
