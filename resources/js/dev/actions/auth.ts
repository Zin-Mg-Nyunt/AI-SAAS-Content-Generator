import type { AuthActions } from '@/composables/actions/auth';

const delay = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Preview-only mock (D-014): no session or account is created and no server is
 * called. To preview server errors: log in (or link Google) with the password
 * "wrong", or register with the email "taken@example.com".
 */
export const mockAuthActions: AuthActions = {
    async login(submission) {
        await delay(600);

        if (submission.password === 'wrong') {
            return {
                ok: false,
                message: "These credentials don't match our records.",
                errors: { email: "These credentials don't match our records." },
            };
        }

        return {
            ok: true,
            message: 'Logged in. (preview: no session was created)',
        };
    },

    async register(submission) {
        await delay(700);

        if (submission.email.trim().toLowerCase() === 'taken@example.com') {
            return {
                ok: false,
                message: 'Please fix the highlighted fields.',
                errors: { email: 'This email is already registered.' },
            };
        }

        return {
            ok: true,
            message:
                'Account created. Check your email to verify it. (preview: nothing was sent)',
        };
    },

    async continueWithGoogle() {
        await delay(300);

        return {
            ok: false,
            message: "Google sign-in isn't available in the preview.",
        };
    },

    async forgotPassword() {
        await delay(600);

        return {
            ok: true,
            message: 'Reset link sent. (preview: nothing was sent)',
        };
    },

    async resetPassword() {
        await delay(700);

        return {
            ok: true,
            message:
                'Password updated. Log in with your new password. Your email is now verified.',
        };
    },

    async linkGoogle(_email, password) {
        await delay(600);

        if (password === 'wrong') {
            return {
                ok: false,
                message: "That password isn't correct.",
                errors: { password: "That password isn't correct." },
            };
        }

        return {
            ok: true,
            message: 'Google sign-in connected. (preview: nothing was linked)',
        };
    },
};
