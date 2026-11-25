import type { ContactActions } from '@/composables/actions/contact';

/**
 * Preview-only mock (D-014): pretends to send the contact form. Nothing is stored
 * or sent. A subject containing "fail" shows the error toast, to preview that state.
 */
export const mockContactActions: ContactActions = {
    async send(submission) {
        await new Promise((resolve) => setTimeout(resolve, 700));

        if (submission.subject.toLowerCase().includes('fail')) {
            return {
                ok: false,
                message:
                    "Couldn't send your message. Please try again in a moment.",
            };
        }

        return {
            ok: true,
            message: "Message sent. Thanks — we'll reply to your email.",
        };
    },
};
