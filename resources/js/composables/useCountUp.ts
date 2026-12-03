import type { Ref } from 'vue';
import { onScopeDispose, readonly, ref, watch } from 'vue';
import { COUNT_UP_MS, countUpValue } from '@/lib/countUp';

/**
 * The number to draw for a server value. It follows `value` at once, except
 * when the value rises while `animate` is true: then it counts up to it.
 * Reduced motion and environments without animation frames show the new value
 * immediately. Presentation only: the server value is never changed.
 */
export function useCountUp(
    value: () => number,
    animate: () => boolean,
): Readonly<Ref<number>> {
    const shown = ref(value());
    let frame: number | null = null;
    let fallback: ReturnType<typeof setTimeout> | null = null;

    function stop(): void {
        if (frame !== null) {
            window.cancelAnimationFrame(frame);
            frame = null;
        }

        if (fallback !== null) {
            clearTimeout(fallback);
            fallback = null;
        }
    }

    watch(value, (to) => {
        stop();

        const from = shown.value;

        if (
            !animate() ||
            to <= from ||
            typeof window === 'undefined' ||
            typeof window.requestAnimationFrame !== 'function' ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            shown.value = to;

            return;
        }

        let startedAt: number | null = null;

        const step = (at: number): void => {
            startedAt ??= at;
            shown.value = countUpValue(from, to, at - startedAt);

            if (shown.value === to) {
                stop();

                return;
            }

            frame = window.requestAnimationFrame(step);
        };

        // Time from the second frame: the first one also paints the page's new
        // data, which would otherwise swallow the start of the count.
        frame = window.requestAnimationFrame(() => {
            frame = window.requestAnimationFrame(step);
        });
        // Frames pause in a hidden tab: still end on the exact value.
        fallback = setTimeout(() => {
            stop();
            shown.value = to;
        }, COUNT_UP_MS + 300);
    });

    onScopeDispose(stop);

    return readonly(shown);
}
