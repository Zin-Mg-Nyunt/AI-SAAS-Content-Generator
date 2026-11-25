import type { InertiaLinkProps } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import { toUrl } from '@/lib/utils';

type Href = NonNullable<InertiaLinkProps['href']>;

export type NavTarget = {
    href: Href;
    /** False when the page can't be opened yet: render the item disabled. */
    available: boolean;
};

/**
 * Decides where a navigation link goes.
 *
 * Normally the link keeps its real href and is available unless `comingSoon`.
 * In the local UI preview (D-012) the server shares `previewRoutes` (real path =>
 * preview path): links open the preview version, and pages without a preview yet
 * are disabled. Production pages never receive that prop, so this branch is inert
 * there; the branch is removed with the preview in Stage E.
 */
export function resolveNavTarget(
    href: Href,
    comingSoon: boolean = false,
    previewRoutes?: Record<string, string>,
): NavTarget {
    if (!previewRoutes) {
        return { href, available: !comingSoon };
    }

    const url = toUrl(href);
    const [path, query] = splitQuery(url);
    const previewPath = previewRoutes[path];

    return previewPath
        ? {
              href: query ? `${previewPath}?${query}` : previewPath,
              available: true,
          }
        : { href, available: false };
}

/** Splits "/auth?mode=login" into ["/auth", "mode=login"]; the hash is dropped. */
function splitQuery(url: string): [string, string] {
    const [withoutHash] = url.split('#');
    const [path, query = ''] = withoutHash.split('?');

    return [path, query];
}

/** Component helper: resolves nav targets against the current page's preview routes. */
export function useNavTarget(): (
    href: Href,
    comingSoon?: boolean,
) => NavTarget {
    const page = usePage();

    return (href, comingSoon = false) =>
        resolveNavTarget(href, comingSoon, page.props.preview?.routes);
}
