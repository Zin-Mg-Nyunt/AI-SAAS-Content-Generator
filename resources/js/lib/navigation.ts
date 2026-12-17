import type { InertiaLinkProps } from '@inertiajs/vue3';

type Href = NonNullable<InertiaLinkProps['href']>;

export type NavTarget = {
    href: Href;
    /** False when the page can't be opened yet: render the item disabled. */
    available: boolean;
};

/**
 * Decides where a navigation link goes: the link keeps its href and is available
 * unless `comingSoon`.
 */
export function resolveNavTarget(
    href: Href,
    comingSoon: boolean = false,
): NavTarget {
    return { href, available: !comingSoon };
}

/** Component helper for nav targets. */
export function useNavTarget(): typeof resolveNavTarget {
    return resolveNavTarget;
}
