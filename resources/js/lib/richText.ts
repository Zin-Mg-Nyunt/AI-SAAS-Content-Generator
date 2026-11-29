/**
 * One typography for generated content (design p9–p11): the live Markdown,
 * the read-only outcome text and the TipTap editor (HLD C1 `RichEditor`) all
 * use it, so the text does not jump when the editor replaces the stream.
 */
export const RICH_TEXT_CLASSES = [
    'text-[15px] leading-7 break-words',
    '[&_p]:my-3 [&_p:first-child]:mt-0',
    '[&_h1]:mt-5 [&_h1]:mb-3 [&_h1]:text-[22px] [&_h1]:leading-tight [&_h1]:font-semibold [&_h1:first-child]:mt-0',
    '[&_h2]:mt-5 [&_h2]:mb-2 [&_h2]:text-lg [&_h2]:leading-snug [&_h2]:font-semibold [&_h2:first-child]:mt-0',
    '[&_h3]:mt-4 [&_h3]:mb-2 [&_h3]:text-base [&_h3]:font-semibold [&_h3:first-child]:mt-0',
    '[&_ul]:my-3 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:my-3 [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:my-1 [&_li>p]:my-0',
    '[&_a]:text-link [&_a]:underline [&_a]:underline-offset-2',
    '[&_strong]:font-semibold [&_blockquote]:border-l-2 [&_blockquote]:border-border [&_blockquote]:pl-4 [&_blockquote]:text-muted-foreground',
    '[&_code]:rounded [&_code]:bg-muted [&_code]:px-1 [&_code]:text-[13px]',
    '[&_hr]:my-5 [&_hr]:border-border',
].join(' ');
