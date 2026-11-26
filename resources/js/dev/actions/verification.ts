import type { VerificationActions } from '@/composables/actions/verification';

/**
 * Preview-only mock (D-014): pretends to send a verification email. Nothing is sent
 * and no server is called.
 */
export const mockVerificationActions: VerificationActions = {
    async resend(email) {
        await new Promise((resolve) => setTimeout(resolve, 600));

        return {
            ok: true,
            message: `Verification email sent${email ? ` to ${email}` : ''}. Check your inbox. (preview: nothing was sent)`,
        };
    },
};
