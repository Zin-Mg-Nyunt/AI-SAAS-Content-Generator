import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { initializeTheme } from '@/composables/useAppearance';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

/** The website name from Settings → General, printed in the page head; the build-time name is the fallback. */
const siteName = (): string =>
    document.querySelector('meta[name="site-name"]')?.getAttribute('content') ||
    import.meta.env.VITE_APP_NAME ||
    'Laravel';

/**
 * Page resolver (replaces the one @inertiajs/vite would inject). Production builds
 * leave out the local preview pages under pages/dev (D-015); development builds
 * include them. Real pages resolve exactly as before.
 */
const pages = import.meta.env.DEV
    ? import.meta.glob<PageModule>('./pages/**/*.vue')
    : import.meta.glob<PageModule>(['./pages/**/*.vue', '!./pages/dev/**']);

type PageModule = { default: DefineComponent };

// Local UI preview (D-012, D-015). Runs only in the browser during development:
// `import.meta.env.DEV` is false in production builds, so this branch is removed
// there, and `!import.meta.env.SSR` keeps it out of the Inertia SSR warm-up, which
// evaluates this file in Node (no `document`). `import.meta.glob` matches nothing
// when resources/js/dev is absent from a production artifact, so the build still works.
// The import starts before the app is created: the page resolver below waits for
// the mocks, and the toolbar mounts once the app has its first page (see the end).
type PreviewBootstrap = {
    bootstrapPreview: () => void;
    mountPreview: () => void;
};

let previewModules: Promise<PreviewBootstrap[]> | undefined;
let previewReady: Promise<void> | undefined;

if (import.meta.env.DEV && !import.meta.env.SSR) {
    const previewBootstrap = import.meta.glob<PreviewBootstrap>(
        './dev/bootstrap.ts',
    );

    // Never block the app: on any failure the page renders without preview mocks.
    previewModules = Promise.all(
        Object.values(previewBootstrap).map((load) => load()),
    ).catch((error: unknown) => {
        console.warn('Preview bootstrap failed to load.', error);

        return [];
    });

    previewReady = previewModules
        .then((modules) => {
            for (const { bootstrapPreview } of modules) {
                bootstrapPreview();
            }
        })
        .catch((error: unknown) => {
            console.warn('Preview mocks failed to register.', error);
        });
}

const inertiaApp = createInertiaApp({
    // A page titled with the app name (the landing page) is not suffixed twice.
    title: (title) =>
        title && title !== siteName() ? `${title} - ${siteName()}` : siteName(),
    resolve: async (name) => {
        // Development only: preview mocks (D-014 `register…` setters) must be
        // registered before any page mounts, because some pages call an action on
        // mount (e.g. Quick Generate resuming a running generation's stream).
        if (import.meta.env.DEV && !import.meta.env.SSR) {
            await previewReady;
        }

        const module = await pages[`./pages/${name}.vue`]?.();

        if (!module) {
            throw new Error(`Page not found: ${name}`);
        }

        return module.default;
    },
    layout: (name) => {
        switch (true) {
            case name === 'dev/Index':
                return null;
            case name.startsWith('public/'):
                return PublicLayout;
            case name.startsWith('admin/'):
            case name.startsWith('dev/admin/'):
                return AdminLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4F46E5',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// Preview toolbar (dev browser only): createInertiaApp resolves after the app has
// mounted its first page, which the toolbar reads through usePage().
if (import.meta.env.DEV && !import.meta.env.SSR) {
    void Promise.all([previewModules, inertiaApp])
        .then(([modules = []]) => {
            for (const { mountPreview } of modules) {
                mountPreview();
            }
        })
        .catch((error: unknown) => {
            console.warn('Preview toolbar failed to mount.', error);
        });
}
