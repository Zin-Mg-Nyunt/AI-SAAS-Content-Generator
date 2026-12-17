import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type { GenerationTracking } from '@/types/generation';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            /** The logo from Settings → General (HLD A7); null until one is uploaded. */
            logoUrl?: string | null;
            auth: Auth;
            sidebarOpen: boolean;
            /** Shared from Phase 3 (wallets); undefined until then. */
            credits?: { available: number };
            /**
             * The user's active generation and unacknowledged outcomes (HLD C6.3).
             * Shared from Stage D; in the preview only on some mock states.
             */
            generationTracking?: GenerationTracking;
            /** Maintenance mode (HLD B5.7): shared on every page from Stage C. */
            maintenance?: { enabled: boolean; message: string };
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
