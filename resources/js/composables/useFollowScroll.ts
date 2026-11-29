import type { Ref } from 'vue';
import { nextTick, ref, watch } from 'vue';
import { isNearBottom } from '@/lib/followScroll';

/**
 * Keeps a scroll box pinned to its end while its content grows (HLD A6 U2
 * auto-scroll), unless the user scrolled up. Call `onScroll` from the box's
 * scroll event; `reset` starts following again (new generation).
 */
export function useFollowScroll(
    box: Ref<HTMLElement | null>,
    content: () => unknown,
): { following: Ref<boolean>; onScroll: () => void; reset: () => void } {
    const following = ref(true);

    function onScroll(): void {
        if (box.value) {
            following.value = isNearBottom(box.value);
        }
    }

    function reset(): void {
        following.value = true;
    }

    watch(content, async () => {
        if (!following.value) {
            return;
        }

        await nextTick();

        if (box.value) {
            box.value.scrollTop = box.value.scrollHeight;
        }
    });

    return { following, onScroll, reset };
}
