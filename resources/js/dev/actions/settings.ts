import type { SettingsActions } from '@/composables/actions/settings';

/**
 * Preview-only mock (D-014): nothing is saved or sent. Current password "wrong",
 * new email "taken@example.com" and 2FA code "000000" preview the server errors.
 */
const pause = () => new Promise((resolve) => setTimeout(resolve, 600));

const invalidCode = {
    ok: false as const,
    message: 'Please check the highlighted field.',
    errors: { code: 'The code is invalid. Try the latest code from your app.' },
};

/** A fake QR code (a pattern, not a real secret). */
const fakeQrSvg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 21 21" shape-rendering="crispEdges"><rect width="21" height="21" fill="#fff"/>${Array.from(
    { length: 21 * 21 },
    (_, i) =>
        (i * 7 + Math.floor(i / 21) * 3) % 5 < 2
            ? `<rect x="${i % 21}" y="${Math.floor(i / 21)}" width="1" height="1"/>`
            : '',
).join('')}</svg>`;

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

    async unlinkGoogle(fields) {
        await pause();

        if (
            'current_password' in fields &&
            fields.current_password === 'wrong'
        ) {
            return {
                ok: false,
                message: 'Please check the highlighted field.',
                errors: {
                    current_password: 'The password is incorrect.',
                },
            };
        }

        return {
            ok: true,
            message: 'Preview: Google would be unlinked from this account.',
        };
    },

    async turnOnTwoFactor() {
        await pause();

        return {
            ok: true,
            message: 'Preview: the 2FA setup page would open next.',
        };
    },

    async turnOffTwoFactor(password) {
        await pause();

        if (password === 'wrong') {
            return {
                ok: false,
                message: 'Please check the highlighted field.',
                errors: { password: 'The password is incorrect.' },
            };
        }

        return {
            ok: true,
            message: 'Preview: two-factor authentication would be off.',
        };
    },

    async regenerateRecoveryCodes(code) {
        await pause();

        if (code === '000000') {
            return invalidCode;
        }

        return {
            ok: true,
            message: 'New recovery codes created. The old ones no longer work.',
            recoveryCodes: [
                '7KQ2-M9XD',
                'P4TA-81LN',
                'ZC6R-HE3W',
                'B95V-QJ2T',
                'N8DU-4KXA',
                'R3FW-7MCP',
                'H62L-TY9E',
                'W5GS-0BZQ',
            ],
        };
    },

    async startNewDevice(code) {
        await pause();

        if (code === '000000') {
            return invalidCode;
        }

        return {
            ok: true,
            message: 'Scan the new QR code.',
            setup: { qrSvg: fakeQrSvg, secret: 'JBSW Y3DP EHPK 3PXP' },
        };
    },

    async confirmNewDevice(code) {
        await pause();

        if (code === '000000') {
            return invalidCode;
        }

        return {
            ok: true,
            message: 'New device connected. The old one no longer works.',
        };
    },

    async deleteAccount(fields) {
        await pause();

        if (fields.password === 'wrong') {
            return {
                ok: false,
                message: 'Please check the highlighted field.',
                errors: { password: 'The password is incorrect.' },
            };
        }

        if (fields.code === '000000') {
            return invalidCode;
        }

        return {
            ok: true,
            message:
                'Preview: the account would be deleted and you would be signed out.',
        };
    },

    async deleteWithGoogle() {
        await pause();

        return {
            ok: true,
            message: 'Preview: you would now be sent to Google to confirm.',
        };
    },
};
