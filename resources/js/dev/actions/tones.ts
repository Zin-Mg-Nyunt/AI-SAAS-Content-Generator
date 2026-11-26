import type { ToneActions } from '@/composables/actions/tones';

/**
 * Preview-only mock (D-014): pretends to save tones. Nothing is stored; the page
 * updates its own list. A name containing "fail" shows the save error, to preview it.
 */
const pause = () => new Promise((resolve) => setTimeout(resolve, 600));

export const mockToneActions: ToneActions = {
    async create(fields) {
        await pause();

        if (fields.name.toLowerCase().includes('fail')) {
            return {
                ok: false,
                message: "Couldn't save the tone. Please try again.",
            };
        }

        return { ok: true, message: 'Tone created.' };
    },

    async update(_id, fields) {
        await pause();

        if (fields.name.toLowerCase().includes('fail')) {
            return {
                ok: false,
                message: "Couldn't save the tone. Please try again.",
            };
        }

        return {
            ok: true,
            message: 'Tone updated. Future generations use the new version.',
        };
    },

    async remove() {
        await pause();

        return { ok: true, message: 'Tone deleted.' };
    },
};
