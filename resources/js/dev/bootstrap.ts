import { registerAuthActions } from '@/composables/actions/auth';
import { registerContactActions } from '@/composables/actions/contact';
import { registerSettingsActions } from '@/composables/actions/settings';
import { registerToneActions } from '@/composables/actions/tones';
import { registerTwoFactorActions } from '@/composables/actions/twoFactor';
import { registerVerificationActions } from '@/composables/actions/verification';
import { mockAuthActions } from './actions/auth';
import { mockContactActions } from './actions/contact';
import { mockSettingsActions } from './actions/settings';
import { mockToneActions } from './actions/tones';
import { mockTwoFactorActions } from './actions/twoFactor';
import { mockVerificationActions } from './actions/verification';
import { mountPreviewToolbar } from './toolbar/mountPreviewToolbar';

/**
 * Preview-only entry point (D-012, D-014, D-015). Loaded by app.ts through
 * `import.meta.glob` behind `import.meta.env.DEV`, so production builds never
 * include it and a production artifact without resources/js/dev still builds.
 * Each UI phase registers its mock actions here.
 */
export function bootstrapPreview(): void {
    registerAuthActions(mockAuthActions);
    registerContactActions(mockContactActions);
    registerSettingsActions(mockSettingsActions);
    registerToneActions(mockToneActions);
    registerTwoFactorActions(mockTwoFactorActions);
    registerVerificationActions(mockVerificationActions);
    mountPreviewToolbar();
}
