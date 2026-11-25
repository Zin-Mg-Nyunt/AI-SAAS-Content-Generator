import type { PublicSiteSettings, User } from '@/types';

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
