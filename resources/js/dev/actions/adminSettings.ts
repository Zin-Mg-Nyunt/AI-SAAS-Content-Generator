import type { AdminSettingsActions } from '@/composables/actions/adminSettings';

const done = (message: string) => ({ ok: true as const, message });

/** Preview-only mock (D-014): nothing is stored and no email is sent. */
export const mockAdminSettingsActions: AdminSettingsActions = {
    saveGeneral: async () => done('General settings saved.'),
    saveRegistration: async (enabled) =>
        done(enabled ? 'Registration opened.' : 'Registration closed.'),
    saveCredits: async () => done('Credit settings saved.'),
    saveEmail: async () => done('Email settings saved.'),
    sendTestEmail: async (recipient) =>
        done(`Test email sent to ${recipient} (preview: nothing was sent).`),
    saveMaintenance: async (enabled) =>
        done(
            enabled
                ? 'Maintenance settings saved. Mode is on.'
                : 'Maintenance settings saved. Mode is off.',
        ),
};
