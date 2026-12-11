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

/**
 * Copies text that is still loading (D-050). `navigator.clipboard.write` is
 * called at once with promise-valued ClipboardItem entries, so Safari keeps
 * the permission of the user's click while the text arrives. Browsers
 * without promise support fall back to copying after the text has loaded.
 * Resolves false when loading or copying fails; never rejects.
 */
export async function copyRichTextFrom(
    content: Promise<{ html: string; plain: string }>,
): Promise<boolean> {
    if (typeof navigator === 'undefined' || !navigator.clipboard) {
        return false;
    }

    if (typeof ClipboardItem !== 'undefined') {
        const html = content.then(
            (loaded) => new Blob([loaded.html], { type: 'text/html' }),
        );
        const plain = content.then(
            (loaded) => new Blob([loaded.plain], { type: 'text/plain' }),
        );
        // Handled below or by the fallback; never an unhandled rejection.
        html.catch(() => undefined);
        plain.catch(() => undefined);

        try {
            await navigator.clipboard.write([
                new ClipboardItem({ 'text/html': html, 'text/plain': plain }),
            ]);

            return true;
        } catch {
            // Falls through: no promise support, or the load failed.
        }
    }

    try {
        const loaded = await content;

        return await copyRichText(loaded.html, loaded.plain);
    } catch {
        return false;
    }
}
