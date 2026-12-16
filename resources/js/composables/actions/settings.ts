import { router } from '@inertiajs/vue3';
import { update as updateAppearance } from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import {
    destroy as cancelEmail,
    resend as resendEmail,
    store as requestEmail,
} from '@/actions/App/Http/Controllers/Settings/EmailChangeController';
import { destroy as unlinkGoogleRoute } from '@/actions/App/Http/Controllers/Settings/GoogleAccountController';
import { store as setupPassword } from '@/actions/App/Http/Controllers/Settings/PasswordSetupController';
import {
    destroy as deleteProfile,
    update as updateProfileRoute,
} from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { update as updatePasswordRoute } from '@/actions/App/Http/Controllers/Settings/SecurityController';
import TwoFactorController from '@/actions/App/Http/Controllers/Settings/TwoFactorController';
import { fieldErrorsOf, isOk, messageOf, sendJson } from '@/lib/http';
import { pageAction } from '@/lib/inertiaAction';
import type { DeleteAccountFields, PasswordChangeFields } from '@/lib/settings';
import type { Appearance } from '@/types';
import type { ActionResult } from './types';

/**
 * Settings actions (HLD U6, B1.3, B1.4, A5; D-014).
 *
 * Profile, email change (resend, cancel), password, "Set a password", theme, Google
 * unlink and deletion are Inertia visits to `/settings/*`: the server redirects back
 * to `/settings?tab=…` with its own toast, or to the password confirmation first (the
 * user then tries again). A Google-only user who must sign in with Google again gets a
 * `reauthenticate` error. Deletion by a Google-only user goes to Google and is
 * finished by the callback. Two-Factor (superadmin only) uses JSON endpoints under
 * `/settings/two-factor`; recovery codes and setup secrets are returned once and kept
 * only in the component's memory.
 */
export type RecoveryCodesResult = ActionResult & {
    /** Shown once; never stored in the browser. */
    recoveryCodes?: string[];
};

export type NewDeviceResult = ActionResult & {
    setup?: { qrSvg: string; secret: string };
};

/** Unlinking Google: the current password, or a new password for a Google-only user (D-041). */
export type GoogleUnlinkFields =
    | { current_password: string }
    | { password: string; password_confirmation: string };

export type SettingsActions = {
    updateProfile(name: string): Promise<ActionResult>;
    requestEmailChange(email: string): Promise<ActionResult>;
    resendEmailChange(): Promise<ActionResult>;
    cancelEmailChange(): Promise<ActionResult>;
    updatePassword(fields: PasswordChangeFields): Promise<ActionResult>;
    sendSetPasswordLink(): Promise<ActionResult>;
    saveTheme(theme: Appearance): Promise<ActionResult>;
    unlinkGoogle(fields: GoogleUnlinkFields): Promise<ActionResult>;
    turnOnTwoFactor(): Promise<ActionResult>;
    turnOffTwoFactor(password: string): Promise<ActionResult>;
    regenerateRecoveryCodes(code: string): Promise<RecoveryCodesResult>;
    startNewDevice(code: string): Promise<NewDeviceResult>;
    confirmNewDevice(code: string): Promise<ActionResult>;
    deleteAccount(fields: DeleteAccountFields): Promise<ActionResult>;
    deleteWithGoogle(
        fields: Pick<DeleteAccountFields, 'confirmation' | 'code'>,
    ): Promise<ActionResult>;
};

const SETTINGS_PAGE = 'user/Settings';
const FAILED = "Couldn't save. Please try again.";

function visitSettings(
    method: 'post' | 'put' | 'patch' | 'delete',
    url: string,
    data: Record<string, unknown> = {},
    failure = FAILED,
): Promise<ActionResult> {
    return pageAction(SETTINGS_PAGE, method, url, data, {
        success: '',
        failure,
    });
}

/** A JSON answer as an ActionResult, with the answer's data for the caller. */
async function json(
    method: string,
    url: string,
    body: Record<string, unknown>,
    fallback: string,
): Promise<ActionResult & { data?: Record<string, unknown> }> {
    const answer = await sendJson(method, url, body);

    if (isOk(answer)) {
        return {
            ok: true,
            message: messageOf(answer, ''),
            data: answer.data ?? {},
        };
    }

    return {
        ok: false,
        message: messageOf(answer, fallback),
        errors: answer ? fieldErrorsOf(answer) : undefined,
    };
}

const serverActions: SettingsActions = {
    updateProfile: (name) =>
        visitSettings('patch', updateProfileRoute.url(), { name }),

    async requestEmailChange(email) {
        const result = await visitSettings('post', requestEmail.url(), {
            new_email: email,
        });

        // The form field is `email`; the server validates `new_email`.
        if (!result.ok && result.errors?.new_email) {
            const { new_email: emailError, ...rest } = result.errors;

            return { ...result, errors: { ...rest, email: emailError } };
        }

        return result;
    },

    resendEmailChange: () => visitSettings('post', resendEmail.url()),

    cancelEmailChange: () => visitSettings('delete', cancelEmail.url()),

    updatePassword: (fields) =>
        visitSettings('put', updatePasswordRoute.url(), { ...fields }),

    sendSetPasswordLink: () => visitSettings('post', setupPassword.url()),

    saveTheme: (theme) =>
        visitSettings(
            'patch',
            updateAppearance.url(),
            { theme },
            "Couldn't save the theme to your account.",
        ),

    unlinkGoogle: (fields) =>
        visitSettings('delete', unlinkGoogleRoute.url(), { ...fields }),

    turnOnTwoFactor: () =>
        visitSettings(
            'post',
            TwoFactorController.store.url(),
            {},
            "Couldn't start the setup. Please try again.",
        ),

    async turnOffTwoFactor(password) {
        const result = await json(
            'delete',
            TwoFactorController.destroy.url(),
            { password },
            "Couldn't turn two-factor authentication off. Please try again.",
        );

        if (result.ok) {
            router.reload({ only: ['twoFactor'] });
        }

        return result;
    },

    async regenerateRecoveryCodes(code) {
        const result = await json(
            'post',
            TwoFactorController.regenerateRecoveryCodes.url(),
            { code },
            "Couldn't create new codes. Please try again.",
        );

        return result.ok
            ? {
                  ok: true,
                  message: result.message,
                  recoveryCodes: result.data?.recoveryCodes as string[],
              }
            : result;
    },

    async startNewDevice(code) {
        const result = await json(
            'post',
            TwoFactorController.startNewDevice.url(),
            { code },
            "Couldn't start the new device setup. Please try again.",
        );

        return result.ok
            ? {
                  ok: true,
                  message: result.message,
                  setup: result.data?.setup as NewDeviceResult['setup'],
              }
            : result;
    },

    async confirmNewDevice(code) {
        const { data: _data, ...result } = await json(
            'post',
            TwoFactorController.confirmNewDevice.url(),
            { code },
            "Couldn't connect the new device. Please try again.",
        );

        return result;
    },

    deleteAccount: (fields) =>
        visitSettings(
            'delete',
            deleteProfile.url(),
            { password: fields.password, confirmation: fields.confirmation },
            "Couldn't delete the account. Please try again.",
        ),

    /**
     * The server answers with a redirect to Google (`prompt=login`), which leaves the
     * site; the callback deletes the account. Only a refusal comes back here.
     */
    deleteWithGoogle: (fields) =>
        new Promise((resolve) => {
            router.delete(deleteProfile.url(), {
                data: { confirmation: fields.confirmation },
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) =>
                    resolve(
                        page.component === SETTINGS_PAGE
                            ? { ok: false, message: '' }
                            : { ok: true, message: '' },
                    ),
                onError: (errors) =>
                    resolve({
                        ok: false,
                        message: Object.values(errors)[0] ?? FAILED,
                        errors: errors as Record<string, string>,
                    }),
                onHttpException: () => {
                    resolve({
                        ok: false,
                        message:
                            "Couldn't continue with Google. Please try again.",
                    });

                    return false;
                },
                onNetworkError: () => {
                    resolve({
                        ok: false,
                        message:
                            "We couldn't reach the server. Check your connection and try again.",
                    });

                    return false;
                },
            });
        }),
};

let implementation: SettingsActions = serverActions;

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
        unlinkGoogle: (fields) => implementation.unlinkGoogle(fields),
        turnOnTwoFactor: () => implementation.turnOnTwoFactor(),
        turnOffTwoFactor: (password) =>
            implementation.turnOffTwoFactor(password),
        regenerateRecoveryCodes: (code) =>
            implementation.regenerateRecoveryCodes(code),
        startNewDevice: (code) => implementation.startNewDevice(code),
        confirmNewDevice: (code) => implementation.confirmNewDevice(code),
        deleteAccount: (fields) => implementation.deleteAccount(fields),
        deleteWithGoogle: (fields) => implementation.deleteWithGoogle(fields),
    };
}
