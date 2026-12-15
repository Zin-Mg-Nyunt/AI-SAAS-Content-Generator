import { router } from '@inertiajs/vue3';
import {
    sendTestEmail,
    updateCredits,
    updateEmail,
    updateGeneral,
    updateMaintenance,
    updateRegistration,
} from '@/actions/App/Http/Controllers/Admin/SettingsController';
import { fieldErrorsOf, isOk, messageOf, sendForm, sendJson } from '@/lib/http';
import type {
    CreditFields,
    EmailFields,
    GeneralFields,
    ImageKind,
} from '@/lib/adminSettings';
import type { ActionResult } from './types';

/**
 * System settings (HLD A7, B5.7; D-014). Every change is audited without
 * secrets. SMTP server settings come from the server environment (D-037).
 *
 * One save route per tab under `/admin/settings`; General is a multipart form because of the
 * images. `POST /admin/settings/email/test` queues one email with the saved sender.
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

/** Runs one save: the server's message on success, its message and field errors otherwise. */
async function run(
    answer: Awaited<ReturnType<typeof sendJson>>,
    fallback: string,
): Promise<ActionResult> {
    if (isOk(answer)) {
        // The page shows what the server stored (image addresses included).
        router.reload();

        return { ok: true, message: messageOf(answer, fallback) };
    }

    return {
        ok: false,
        message: messageOf(answer, "Couldn't save. Please try again."),
        errors: answer ? fieldErrorsOf(answer) : undefined,
    };
}

const serverActions: AdminSettingsActions = {
    async saveGeneral(fields, images) {
        const form = new FormData();
        form.set('site_name', fields.site_name);
        form.set('description', fields.description);
        form.set('support_email', fields.support_email);

        for (const [platform, url] of Object.entries(fields.social)) {
            form.set(`social[${platform}]`, url);
        }

        for (const [kind, image] of Object.entries(images)) {
            if (image instanceof File) {
                form.set(kind, image);
            } else if (image === null) {
                form.set(`remove_${kind}`, '1');
            }
        }

        return run(
            await sendForm('post', updateGeneral.url(), form),
            'General settings saved.',
        );
    },
    async saveRegistration(enabled) {
        return run(
            await sendJson('put', updateRegistration.url(), { enabled }),
            'Registration settings saved.',
        );
    },
    async saveCredits(fields) {
        return run(
            await sendJson('put', updateCredits.url(), {
                signup_bonus: fields.signup_bonus,
                generation_cost: fields.generation_cost,
            }),
            'Credit settings saved.',
        );
    },
    async saveEmail(fields) {
        return run(
            await sendJson('put', updateEmail.url(), { ...fields }),
            'Email settings saved.',
        );
    },
    async sendTestEmail(recipient) {
        const answer = await sendJson('post', sendTestEmail.url(), {
            recipient,
        });

        return isOk(answer)
            ? { ok: true, message: messageOf(answer, 'Test email queued.') }
            : {
                  ok: false,
                  message: messageOf(
                      answer,
                      "Couldn't send the test email. Please try again.",
                  ),
                  errors: answer ? fieldErrorsOf(answer) : undefined,
              };
    },
    async saveMaintenance(enabled, message) {
        return run(
            await sendJson('put', updateMaintenance.url(), {
                enabled,
                message,
            }),
            'Maintenance settings saved.',
        );
    },
};

let implementation: AdminSettingsActions = serverActions;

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
