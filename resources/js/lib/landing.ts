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

/** What a pricing card's button does (HLD A4.2 §6, B5.7, G-35). */
export type PricingCta =
    | { kind: 'link'; label: string; href: string }
    | { kind: 'verify-email'; label: string }
    | { kind: 'disabled'; label: string };

/**
 * Maintenance pauses purchases for everyone. Guests get Get Started (register, or
 * login when registration is off) with Billing as the intended page; unverified
 * users are told to verify first; verified users go to Billing with the package.
 */
export function pricingCta(
    user: User | null | undefined,
    settings: Pick<PublicSiteSettings, 'registration_enabled' | 'maintenance'>,
    packageId: number,
): PricingCta {
    if (settings.maintenance.enabled) {
        return {
            kind: 'disabled',
            label: 'Purchases are paused during maintenance',
        };
    }

    const billing = `/billing?package=${packageId}`;

    if (!user) {
        const mode = settings.registration_enabled ? 'register' : 'login';

        return {
            kind: 'link',
            label: 'Get Started',
            href: `/auth?mode=${mode}&intended=${encodeURIComponent(billing)}`,
        };
    }

    if (user.email_verified_at === null) {
        return { kind: 'verify-email', label: 'Buy Credits' };
    }

    return { kind: 'link', label: 'Buy Credits', href: billing };
}
