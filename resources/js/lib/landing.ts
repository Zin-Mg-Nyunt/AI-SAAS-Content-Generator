import type { PublicSiteSettings, TemplateSummary, User } from '@/types';

/** Where the landing page's account buttons lead (HLD A4.2 §1–2, A5, G-20). */
export type LandingAuthLinks =
    | { kind: 'guest'; login: string; getStarted: string; heroPrimary: string }
    | { kind: 'signed-in'; label: string; href: string; heroPrimary: string };

/**
 * Guests get Login and Get Started. Get Started opens registration unless
 * registration is off or maintenance blocks sign-ups, then it opens login.
 * Signed-in visitors get "Go to Dashboard" (admins: "Admin Panel"), and the
 * hero's main button goes straight to Generate.
 */
export function landingAuthLinks(
    user: User | null | undefined,
    settings: Pick<PublicSiteSettings, 'registration_enabled' | 'maintenance'>,
): LandingAuthLinks {
    if (user) {
        const isAdmin = user.role === 'admin';

        return {
            kind: 'signed-in',
            label: isAdmin ? 'Admin Panel' : 'Go to Dashboard',
            href: isAdmin ? '/admin' : '/dashboard',
            heroPrimary: '/generate',
        };
    }

    const registrationOpen =
        settings.registration_enabled && !settings.maintenance.enabled;
    const getStarted = registrationOpen
        ? '/auth?mode=register'
        : '/auth?mode=login';

    return {
        kind: 'guest',
        login: '/auth?mode=login',
        getStarted,
        heroPrimary: getStarted,
    };
}

/** In-page sections linked from the navbar and footer, in page order. */
export const landingSections = [
    { id: 'features', label: 'Features' },
    { id: 'how-it-works', label: 'How It Works' },
    { id: 'templates', label: 'Templates' },
    { id: 'pricing', label: 'Pricing' },
    { id: 'about', label: 'About' },
    { id: 'contact', label: 'Contact' },
] as const;

/** Template cards shown before "Show all templates" (HLD A4.2 §5, starting value). */
export const LANDING_TEMPLATE_LIMIT = 12;

/** Templates in one category, or all of them when no category is selected. */
export function filterTemplatesByCategory(
    templates: TemplateSummary[],
    categoryId: number | null,
): TemplateSummary[] {
    return categoryId === null
        ? templates
        : templates.filter((template) => template.category_id === categoryId);
}

/**
 * Where a template card leads (HLD A4.2 §5): signed-in visitors go straight to
 * Generate with the template preselected; guests log in first and land there after.
 */
export function templateHref(
    user: User | null | undefined,
    slug: string,
): string {
    const generate = `/generate?template=${encodeURIComponent(slug)}`;

    return user
        ? generate
        : `/auth?mode=login&intended=${encodeURIComponent(generate)}`;
}
