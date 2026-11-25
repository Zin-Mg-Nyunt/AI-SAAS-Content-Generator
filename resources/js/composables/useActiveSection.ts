import type { Ref } from 'vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Tracks which page section is in view, for highlighting the matching nav link
 * (HLD A4.2 §1). Uses IntersectionObserver; a section counts as active while it
 * crosses the band just below the sticky navbar.
 */
export function useActiveSection(sectionIds: string[]): Ref<string | null> {
    const activeId = ref<string | null>(null);
    let observer: IntersectionObserver | null = null;

    onMounted(() => {
        observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        activeId.value = entry.target.id;
                    }
                }
            },
            { rootMargin: '-80px 0px -60% 0px' },
        );

        for (const id of sectionIds) {
            const element = document.getElementById(id);

            if (element) {
                observer.observe(element);
            }
        }
    });

    onBeforeUnmount(() => observer?.disconnect());

    return activeId;
}

/**
 * Smoothly scrolls to a section and updates the URL hash without a page visit.
 * Respects prefers-reduced-motion.
 */
export function scrollToSection(id: string): void {
    const element = document.getElementById(id);

    if (!element) {
        return;
    }

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    element.scrollIntoView({
        behavior: reduceMotion ? 'auto' : 'smooth',
        block: 'start',
    });
    history.replaceState(history.state, '', `#${id}`);
}
