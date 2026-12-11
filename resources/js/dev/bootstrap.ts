import { registerAdminCatalogActions } from '@/composables/actions/adminCatalog';
import { registerAdminProviderActions } from '@/composables/actions/adminProviders';
import { registerAdminSettingsActions } from '@/composables/actions/adminSettings';
import { registerAdminUserActions } from '@/composables/actions/adminUsers';
import { registerAuthActions } from '@/composables/actions/auth';
import { registerBillingActions } from '@/composables/actions/billing';
import { registerContactActions } from '@/composables/actions/contact';
import {
    registerContentActions,
    registerContentCopyLoader,
} from '@/composables/actions/content';
import { registerGenerationTransport } from '@/composables/actions/generation';
import { registerMessageActions } from '@/composables/actions/messages';
import { registerSettingsActions } from '@/composables/actions/settings';
import { registerToneActions } from '@/composables/actions/tones';
import { registerTwoFactorActions } from '@/composables/actions/twoFactor';
import { registerVerificationActions } from '@/composables/actions/verification';
import { mockAdminCatalogActions } from './actions/adminCatalog';
import { mockAdminProviderActions } from './actions/adminProviders';
import { mockAdminSettingsActions } from './actions/adminSettings';
import { mockAdminUserActions } from './actions/adminUsers';
import { mockAuthActions } from './actions/auth';
import { mockBillingActions } from './actions/billing';
import { mockContactActions } from './actions/contact';
import { mockContentActions, mockContentCopyLoader } from './actions/content';
import { mockGenerationTransport } from './actions/generation';
import { mockMessageActions } from './actions/messages';
import { mockSettingsActions } from './actions/settings';
import { mockToneActions } from './actions/tones';
import { mockTwoFactorActions } from './actions/twoFactor';
import { mockVerificationActions } from './actions/verification';
import { mountPreviewToolbar } from './toolbar/mountPreviewToolbar';

/**
 * Preview-only entry point (D-012, D-014, D-015). Loaded by app.ts through
 * `import.meta.glob` behind `import.meta.env.DEV`, so production builds never
 * include it and a production artifact without resources/js/dev still builds.
 * Each UI phase registers its mock actions here. app.ts calls this before any
 * page mounts, so pages that call an action on mount already get the mock.
 *
 * Only under /dev/ui: real pages talk to the real server. Nothing links from
 * one to the other, so the page the tab was opened on decides.
 */
export function bootstrapPreview(): void {
    if (!window.location.pathname.startsWith('/dev/ui')) {
        return;
    }

    registerAdminCatalogActions(mockAdminCatalogActions);
    registerAdminProviderActions(mockAdminProviderActions);
    registerAdminSettingsActions(mockAdminSettingsActions);
    registerAdminUserActions(mockAdminUserActions);
    registerAuthActions(mockAuthActions);
    registerBillingActions(mockBillingActions);
    registerContactActions(mockContactActions);
    registerContentActions(mockContentActions);
    registerContentCopyLoader(mockContentCopyLoader);
    registerGenerationTransport(mockGenerationTransport);
    registerMessageActions(mockMessageActions);
    registerSettingsActions(mockSettingsActions);
    registerToneActions(mockToneActions);
    registerTwoFactorActions(mockTwoFactorActions);
    registerVerificationActions(mockVerificationActions);
}

/**
 * Mounts the preview toolbar. app.ts calls this only after the Inertia app has
 * mounted its first page, because the toolbar reads that page through usePage().
 */
export function mountPreview(): void {
    mountPreviewToolbar();
}
