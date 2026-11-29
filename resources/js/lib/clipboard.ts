/**
 * Copy (HLD A6 U2, U3a: "Copy (rich + plain)"). Writes HTML and plain text
 * together where the browser supports it, so pasting into a rich editor keeps
 * headings and lists and pasting into a plain field keeps the text. Falls
 * back to plain text only. Returns false when the browser refuses.
 */
export async function copyRichText(
    html: string,
    plain: string,
): Promise<boolean> {
    if (typeof navigator === 'undefined' || !navigator.clipboard) {
        return false;
    }

    try {
        if (typeof ClipboardItem !== 'undefined' && html !== '') {
            await navigator.clipboard.write([
                new ClipboardItem({
                    'text/html': new Blob([html], { type: 'text/html' }),
                    'text/plain': new Blob([plain], { type: 'text/plain' }),
                }),
            ]);

            return true;
        }

        await navigator.clipboard.writeText(plain);

        return true;
    } catch {
        try {
            await navigator.clipboard.writeText(plain);

            return true;
        } catch {
            return false;
        }
    }
}

export const COPY_MESSAGES = {
    copied: 'Copied to the clipboard.',
    failed: "Couldn't copy. Please select the text and copy it manually.",
} as const;
