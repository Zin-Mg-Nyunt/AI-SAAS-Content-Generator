import type {
    CreditFields,
    EmailFields,
    GeneralFields,
    ImageKind,
} from '@/lib/adminSettings';
import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * System settings (HLD A7, B5.7; D-014). Every change is audited without
 * secrets. SMTP server settings come from the server environment (D-037).
 *
 * Stage D (admin + 2FA): one update route per tab under `/admin/settings`,
 * and `POST /admin/settings/email/test`, which sends one queued email.
 */
export type AdminSettingsActions = {
    saveGeneral(
        fields: GeneralFields,
        /** A File replaces the image, null removes it, undefined keeps it. */
        images: Partial<Record<ImageKind, File | null>>,
    ): Promise<ActionResult>;
    saveRegistration(enabled: boolean): Promise<ActionResult>;
    saveCredits(fields: CreditFields): Promise<ActionResult>;
    saveEmail(fields: EmailFields): Promise<ActionResult>;
    sendTestEmail(recipient: string): Promise<ActionResult>;
    saveMaintenance(enabled: boolean, message: string): Promise<ActionResult>;
};

const notConnectedActions: AdminSettingsActions = {
    saveGeneral: async () => notConnected,
    saveRegistration: async () => notConnected,
    saveCredits: async () => notConnected,
    saveEmail: async () => notConnected,
    sendTestEmail: async () => notConnected,
    saveMaintenance: async () => notConnected,
};

let implementation: AdminSettingsActions = notConnectedActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerAdminSettingsActions(
    actions: AdminSettingsActions,
): void {
    implementation = actions;
}

export function useAdminSettingsActions(): AdminSettingsActions {
    return {
        saveGeneral: (fields, images) =>
            implementation.saveGeneral(fields, images),
        saveRegistration: (enabled) => implementation.saveRegistration(enabled),
        saveCredits: (fields) => implementation.saveCredits(fields),
        saveEmail: (fields) => implementation.saveEmail(fields),
        sendTestEmail: (recipient) => implementation.sendTestEmail(recipient),
        saveMaintenance: (enabled, message) =>
            implementation.saveMaintenance(enabled, message),
    };
}
