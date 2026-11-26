import type { PasswordChangeFields } from '@/lib/settings';
import type { Appearance } from '@/types';
import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Settings actions (HLD U6, B1.3; D-014).
 *
 * Stage D: profile and password go to Fortify's profile/password updates
 * (password change revokes other sessions); the email change, resend and
 * cancel go to the email-change endpoints (link to the new address, 60 min);
 * "Set a password" sends the standard reset email; the theme is saved to
 * `users.theme`.
 */
export type SettingsActions = {
    updateProfile(name: string): Promise<ActionResult>;
    requestEmailChange(email: string): Promise<ActionResult>;
    resendEmailChange(): Promise<ActionResult>;
    cancelEmailChange(): Promise<ActionResult>;
    updatePassword(fields: PasswordChangeFields): Promise<ActionResult>;
    sendSetPasswordLink(): Promise<ActionResult>;
    saveTheme(theme: Appearance): Promise<ActionResult>;
};

const notConnectedActions: SettingsActions = {
    updateProfile: async () => notConnected,
    requestEmailChange: async () => notConnected,
    resendEmailChange: async () => notConnected,
    cancelEmailChange: async () => notConnected,
    updatePassword: async () => notConnected,
    sendSetPasswordLink: async () => notConnected,
    saveTheme: async () => notConnected,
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
    };
}
