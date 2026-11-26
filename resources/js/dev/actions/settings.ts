import type { SettingsActions } from '@/composables/actions/settings';

/**
 * Preview-only mock (D-014): nothing is saved or sent. Current password "wrong"
 * and new email "taken@example.com" preview the server errors.
 */
const pause = () => new Promise((resolve) => setTimeout(resolve, 600));

export const mockSettingsActions: SettingsActions = {
    async updateProfile() {
        await pause();

        return { ok: true, message: 'Profile saved.' };
    },

    async requestEmailChange(email) {
        await pause();

        if (email.trim().toLowerCase() === 'taken@example.com') {
            return {
                ok: false,
                message: 'Please check the highlighted field.',
                errors: { email: 'This email is already in use.' },
            };
        }

        return { ok: true, message: `We sent a link to ${email}.` };
    },

    async resendEmailChange() {
        await pause();

        return { ok: true, message: 'Link sent again.' };
    },

    async cancelEmailChange() {
        await pause();

        return { ok: true, message: 'Email change cancelled.' };
    },

    async updatePassword(fields) {
        await pause();

        if (fields.current_password === 'wrong') {
            return {
                ok: false,
                message: 'Please check the highlighted field.',
                errors: {
                    current_password: 'The current password is incorrect.',
                },
            };
        }

        return {
            ok: true,
            message: 'Password updated. Other devices were signed out.',
        };
    },

    async sendSetPasswordLink() {
        await pause();

        return { ok: true, message: 'We sent a link to set your password.' };
    },

    async saveTheme() {
        return { ok: true, message: 'Appearance saved.' };
    },
};
