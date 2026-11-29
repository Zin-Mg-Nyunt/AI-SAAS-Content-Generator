import type { ContentActions } from '@/composables/actions/content';
import { downloadTextFile } from '@/lib/download';
import { mockContentText } from './generation';

/**
 * Preview-only mock (D-014): pretends to save the edited content and builds
 * the TXT export in the browser. Nothing is stored. Content whose HTML
 * contains "fail" shows the save error, to preview it.
 */
const pause = () => new Promise((resolve) => setTimeout(resolve, 600));

export const mockContentActions: ContentActions = {
    async save(_id, html) {
        await pause();

        if (html.toLowerCase().includes('fail')) {
            return {
                ok: false,
                message: "Couldn't save your changes. Please try again.",
            };
        }

        return { ok: true, message: 'Changes saved.' };
    },

    async exportTxt(id) {
        await pause();

        const text =
            mockContentText(id) ??
            'Preview export: the real TXT is built by the server in Stage D.';

        downloadTextFile(`content-${id.toLowerCase()}.txt`, text);

        return { ok: true, message: 'TXT file downloaded.' };
    },
};
