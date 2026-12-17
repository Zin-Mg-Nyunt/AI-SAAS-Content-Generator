import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';
import { initializeTheme } from '@/composables/useAppearance';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

/** The website name from Settings → General, printed in the page head; the build-time name is the fallback. */
const siteName = (): string =>
    document.querySelector('meta[name="site-name"]')?.getAttribute('content') ||
    import.meta.env.VITE_APP_NAME ||
    'Laravel';

/** Page resolver (replaces the one @inertiajs/vite would inject). */
const pages = import.meta.glob<PageModule>('./pages/**/*.vue');

type PageModule = { default: DefineComponent };

createInertiaApp({
    // A page titled with the app name (the landing page) is not suffixed twice.
    title: (title) =>
        title && title !== siteName() ? `${title} - ${siteName()}` : siteName(),
    resolve: async (name) => {
        const module = await pages[`./pages/${name}.vue`]?.();

        if (!module) {
            throw new Error(`Page not found: ${name}`);
        }

        return module.default;
    },
    layout: (name) => {
        switch (true) {
            case name.startsWith('public/'):
                return PublicLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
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
