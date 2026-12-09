import type { DeleteAccountFields, PasswordChangeFields } from '@/lib/settings';
import type { Appearance } from '@/types';
import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Settings actions (HLD U6, B1.3; D-014).
 *
 * Stage D: profile and password go to Fortify's profile/password updates
 * (password change revokes other sessions); the email change, resend and
 * cancel go to the email-change endpoints (link to the new address, 60 min; the link opens a
 * confirmation page and the change is a separate POST to the same URL, D-044);
 * "Set a password" sends the standard reset email; the theme is saved to
 * `users.theme`. Two-Factor (admins): both actions first check a current code,
 * then regenerate recovery codes or start re-enrolment of a new device.
 * Deletion (B1.4) posts the password (+ 2FA code for admins) and "DELETE";
 * Google-only users go through the Google re-authentication redirect instead.
 */
export type RecoveryCodesResult = ActionResult & {
    /** Shown once; never stored in the browser. */
    recoveryCodes?: string[];
};

export type NewDeviceResult = ActionResult & {
    setup?: { qrSvg: string; secret: string };
};

export type SettingsActions = {
    updateProfile(name: string): Promise<ActionResult>;
    requestEmailChange(email: string): Promise<ActionResult>;
    resendEmailChange(): Promise<ActionResult>;
    cancelEmailChange(): Promise<ActionResult>;
    updatePassword(fields: PasswordChangeFields): Promise<ActionResult>;
    sendSetPasswordLink(): Promise<ActionResult>;
    saveTheme(theme: Appearance): Promise<ActionResult>;
    regenerateRecoveryCodes(code: string): Promise<RecoveryCodesResult>;
    startNewDevice(code: string): Promise<NewDeviceResult>;
    confirmNewDevice(code: string): Promise<ActionResult>;
    deleteAccount(fields: DeleteAccountFields): Promise<ActionResult>;
    deleteWithGoogle(
        fields: Pick<DeleteAccountFields, 'confirmation' | 'code'>,
    ): Promise<ActionResult>;
};

const notConnectedActions: SettingsActions = {
    updateProfile: async () => notConnected,
    requestEmailChange: async () => notConnected,
    resendEmailChange: async () => notConnected,
    cancelEmailChange: async () => notConnected,
    updatePassword: async () => notConnected,
    sendSetPasswordLink: async () => notConnected,
    saveTheme: async () => notConnected,
    regenerateRecoveryCodes: async () => notConnected,
    startNewDevice: async () => notConnected,
    confirmNewDevice: async () => notConnected,
    deleteAccount: async () => notConnected,
    deleteWithGoogle: async () => notConnected,
};

let implementation: SettingsActions = notConnectedActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerSettingsActions(actions: SettingsActions): void {
    implementation = actions;
}

export function useSettingsActions(): SettingsActions {
    return {
        updateProfile: (name) => implementation.updateProfile(name),
        requestEmailChange: (email) => implementation.requestEmailChange(email),
        resendEmailChange: () => implementation.resendEmailChange(),
        cancelEmailChange: () => implementation.cancelEmailChange(),
        updatePassword: (fields) => implementation.updatePassword(fields),
        sendSetPasswordLink: () => implementation.sendSetPasswordLink(),
        saveTheme: (theme) => implementation.saveTheme(theme),
        regenerateRecoveryCodes: (code) =>
            implementation.regenerateRecoveryCodes(code),
        startNewDevice: (code) => implementation.startNewDevice(code),
        confirmNewDevice: (code) => implementation.confirmNewDevice(code),
        deleteAccount: (fields) => implementation.deleteAccount(fields),
        deleteWithGoogle: (fields) => implementation.deleteWithGoogle(fields),
    };
}
