import type { TwoFactorActions } from '@/composables/actions/twoFactor';

const delay = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Preview-only mock (D-014): no session changes. The code "000000" (or a recovery
 * code "invalid") previews the invalid-code state; any other complete code works.
 */
export const mockTwoFactorActions: TwoFactorActions = {
    async confirmSetup(code) {
        await delay(600);

        if (code === '000000') {
            return {
                ok: false,
                message: "That code isn't valid.",
                errors: {
                    code: "That code isn't valid. Check the time on your device and try again.",
                },
            };
        }

        return {
            ok: true,
            message: 'Authenticator linked.',
            recoveryCodes: [
                '7KQ2-9XHD',
                'M4TR-2WPA',
                'Q8LN-6ZVE',
                'H3JC-5RYB',
                'W9PF-1KDS',
                'B6XU-8MTG',
                'N2EA-4QHL',
                'T5VZ-7CJR',
            ],
        };
    },

    async challenge(answer) {
        await delay(600);

        const invalid =
            'code' in answer
                ? answer.code === '000000'
                : answer.recovery_code.toLowerCase() === 'invalid';

        if (invalid) {
            const field = 'code' in answer ? 'code' : 'recovery_code';
            const message =
                field === 'code'
                    ? "That code isn't valid. 3 attempts left this minute."
                    : "That recovery code isn't valid or was already used.";

            return { ok: false, message, errors: { [field]: message } };
        }

        return {
            ok: true,
            message: 'Verified. (preview: no admin session was created)',
        };
    },

    async finishSetup() {
        await delay(400);

        return {
            ok: true,
            message:
                'Two-factor authentication is on. (preview: no admin session)',
        };
    },

    async cancelSetup() {
        await delay(300);

        return {
            ok: true,
            message: 'Setup cancelled. (preview: nothing changed)',
        };
    },

    async logout() {
        await delay(300);

        return {
            ok: true,
            message: 'Logged out. (preview: no session existed)',
        };
    },
};
