import { afterEach, describe, expect, it, vi } from 'vitest';
import { copyRichTextFrom } from '@/lib/clipboard';

type Entries = Record<string, Promise<Blob>>;

/** A minimal ClipboardItem that keeps its (promise) entries, as browsers do. */
class FakeClipboardItem {
    constructor(public entries: Entries) {}
}

function stubClipboard(write: (items: FakeClipboardItem[]) => Promise<void>) {
    const writeText = vi.fn(async () => undefined);
    const clipboard = { write: vi.fn(write), writeText };
    vi.stubGlobal('navigator', { clipboard });
    vi.stubGlobal('ClipboardItem', FakeClipboardItem);

    return clipboard;
}

const loaded = (html: string, plain: string) =>
    Promise.resolve({ html, plain });

afterEach(() => vi.unstubAllGlobals());

describe('copyRichTextFrom', () => {
    it('starts the clipboard write at once, before the text has loaded', async () => {
        let resolve: (value: {
            html: string;
            plain: string;
        }) => void = () => {};
        const content = new Promise<{ html: string; plain: string }>((done) => {
            resolve = done;
        });
        const texts: string[] = [];
        const clipboard = stubClipboard(async ([item]) => {
            texts.push(await (await item.entries['text/plain']).text());
            texts.push(await (await item.entries['text/html']).text());
        });

        const copying = copyRichTextFrom(content);

        expect(clipboard.write).toHaveBeenCalledTimes(1);

        resolve({ html: '<p>Full</p>', plain: 'Full' });

        await expect(copying).resolves.toBe(true);
        expect(texts).toEqual(['Full', '<p>Full</p>']);
    });

    it('resolves false, never throws, when the text cannot be loaded', async () => {
        const clipboard = stubClipboard(async ([item]) => {
            await item.entries['text/html'];
        });

        await expect(
            copyRichTextFrom(Promise.reject(new Error('404'))),
        ).resolves.toBe(false);
        expect(clipboard.writeText).not.toHaveBeenCalled();
    });

    it('falls back to copying after loading when promise entries are not supported', async () => {
        const clipboard = stubClipboard(async ([item]) => {
            if (item.entries['text/html'] instanceof Promise) {
                throw new TypeError('Promises are not supported');
            }
        });

        await expect(copyRichTextFrom(loaded('<p>A</p>', 'A'))).resolves.toBe(
            true,
        );
        expect(clipboard.write).toHaveBeenCalledTimes(2);
    });

    it('resolves false without a clipboard', async () => {
        vi.stubGlobal('navigator', {});

        await expect(copyRichTextFrom(loaded('<p>A</p>', 'A'))).resolves.toBe(
            false,
        );
    });
});
