/**
 * Preview-only: registry of every screen in the HLD page inventory (A3) for the
 * /dev/ui index, the preview toolbar and preview-mode navigation (D-012).
 * Set `status: 'ready'` when a UI phase ships the screen's preview route.
 */

export type PreviewGroup =
    | 'Public'
    | 'Auth'
    | 'User'
    | 'Admin'
    | 'Preview tools';

export type PreviewScreen = {
    group: PreviewGroup;
    title: string;
    /** Real application path the screen will live at (Stage D). */
    realPath: string;
    /** Local preview path under /dev/ui. */
    previewPath: string;
    hld: string;
    uiPhase: string;
    status: 'ready' | 'pending';
    /** Values for `?state=` that the preview route understands. */
    states?: string[];
    /** Persona to open the screen with. */
    persona?: 'guest' | 'unverified' | 'user' | 'admin';
};

export const previewScreens: PreviewScreen[] = [
    {
        group: 'Public',
        title: 'Landing page',
        realPath: '/',
        previewPath: '/dev/ui/landing',
        hld: 'A4',
        uiPhase: 'A1',
        status: 'pending',
        persona: 'guest',
        states: ['default', 'empty', 'error', 'terms', 'privacy'],
    },
    {
        group: 'Auth',
        title: 'Authentication',
        realPath: '/auth',
        previewPath: '/dev/ui/auth',
        hld: 'A5',
        uiPhase: 'A2',
        status: 'pending',
        persona: 'guest',
        states: [
            'login',
            'register',
            'registration-closed',
            'forgot',
            'reset',
            'two-factor-setup',
            'two-factor',
            'suspended',
        ],
    },
    {
        group: 'User',
        title: 'Dashboard',
        realPath: '/dashboard',
        previewPath: '/dev/ui/dashboard',
        hld: 'A6 U1',
        uiPhase: 'A3',
        status: 'pending',
        states: ['default', 'empty'],
    },
    {
        group: 'User',
        title: 'Generate content',
        realPath: '/generate',
        previewPath: '/dev/ui/generate',
        hld: 'A6 U2',
        uiPhase: 'A5',
        status: 'pending',
        states: ['completed', 'incomplete', 'failed', 'expired', 'cancelled'],
    },
    {
        group: 'User',
        title: 'Content history',
        realPath: '/content',
        previewPath: '/dev/ui/content',
        hld: 'A6 U3',
        uiPhase: 'A6',
        status: 'pending',
        states: ['default', 'empty', 'no-results'],
    },
    {
        group: 'User',
        title: 'Content detail / editor',
        realPath: '/content/{id}',
        previewPath: '/dev/ui/content/{id}',
        hld: 'A6 U3a',
        uiPhase: 'A6',
        status: 'pending',
    },
    {
        group: 'User',
        title: 'My tones',
        realPath: '/tones',
        previewPath: '/dev/ui/tones',
        hld: 'A6 U4',
        uiPhase: 'A4',
        status: 'pending',
        states: ['default', 'empty', 'limit-reached'],
    },
    {
        group: 'User',
        title: 'Credit & billing',
        realPath: '/billing',
        previewPath: '/dev/ui/billing',
        hld: 'A6 U5',
        uiPhase: 'A7',
        status: 'pending',
        states: ['default', 'checkout-success', 'checkout-cancel'],
    },
    {
        group: 'User',
        title: 'Profile / settings',
        realPath: '/settings',
        previewPath: '/dev/ui/settings',
        hld: 'A6 U6',
        uiPhase: 'A4',
        status: 'pending',
    },
    {
        group: 'Admin',
        title: 'Admin dashboard',
        realPath: '/admin',
        previewPath: '/dev/ui/admin',
        hld: 'A7',
        uiPhase: 'A8',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'Contact messages',
        realPath: '/admin/messages',
        previewPath: '/dev/ui/admin/messages',
        hld: 'A7',
        uiPhase: 'A8',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'User management',
        realPath: '/admin/users',
        previewPath: '/dev/ui/admin/users',
        hld: 'A7',
        uiPhase: 'A9',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'User detail',
        realPath: '/admin/users/{id}',
        previewPath: '/dev/ui/admin/users/{id}',
        hld: 'A7',
        uiPhase: 'A9',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'Templates & categories',
        realPath: '/admin/templates',
        previewPath: '/dev/ui/admin/templates',
        hld: 'A7, B5.1',
        uiPhase: 'A10',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'Template form',
        realPath: '/admin/templates/create',
        previewPath: '/dev/ui/admin/templates/create',
        hld: 'A7, B5.1',
        uiPhase: 'A10',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'System tones',
        realPath: '/admin/tones',
        previewPath: '/dev/ui/admin/tones',
        hld: 'A7, B5.2',
        uiPhase: 'A10',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'Credit packages',
        realPath: '/admin/packages',
        previewPath: '/dev/ui/admin/packages',
        hld: 'A7',
        uiPhase: 'A10',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'Transactions',
        realPath: '/admin/transactions',
        previewPath: '/dev/ui/admin/transactions',
        hld: 'A7',
        uiPhase: 'A11',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'AI providers',
        realPath: '/admin/providers',
        previewPath: '/dev/ui/admin/providers',
        hld: 'A7, B5.5',
        uiPhase: 'A11',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'Provider detail',
        realPath: '/admin/providers/{id}',
        previewPath: '/dev/ui/admin/providers/{id}',
        hld: 'A7',
        uiPhase: 'A11',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'Activity logs & system errors',
        realPath: '/admin/activity-logs',
        previewPath: '/dev/ui/admin/activity-logs',
        hld: 'A7, C7.5',
        uiPhase: 'A11',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Admin',
        title: 'System settings',
        realPath: '/admin/settings',
        previewPath: '/dev/ui/admin/settings',
        hld: 'A7, B5.7',
        uiPhase: 'A12',
        status: 'pending',
        persona: 'admin',
    },
    {
        group: 'Preview tools',
        title: 'Components (user shell)',
        realPath: '—',
        previewPath: '/dev/ui/components',
        hld: 'Design System',
        uiPhase: 'Phase 0',
        status: 'ready',
    },
    {
        group: 'Preview tools',
        title: 'Components (admin shell)',
        realPath: '—',
        previewPath: '/dev/ui/admin/components',
        hld: 'Design System',
        uiPhase: 'Phase 0',
        status: 'ready',
        persona: 'admin',
    },
];

/** Finds the registered screen for a preview URL path, matching `{id}` segments. */
export function findPreviewScreen(pathname: string): PreviewScreen | undefined {
    return previewScreens.find((screen) => {
        const pattern = screen.previewPath
            .replace(/[.*+?^$()|[\]\\]/g, '\\$&')
            .replace(/\{[^}]+\}/g, '[^/]+');

        return new RegExp(`^${pattern}/?$`).test(pathname);
    });
}

/** Maps a real application path to its ready preview path, if any (preview-mode nav). */
export function previewPathFor(realPath: string): string | undefined {
    return previewScreens.find(
        (screen) => screen.realPath === realPath && screen.status === 'ready',
    )?.previewPath;
}
