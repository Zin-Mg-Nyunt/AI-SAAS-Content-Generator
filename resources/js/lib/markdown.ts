import DOMPurify from 'dompurify';
import MarkdownIt from 'markdown-it';

/**
 * Streaming render (HLD C1 "Streaming render", A6 U2): the model writes
 * Markdown; the Output Box renders the growing text with markdown-it and
 * sanitises the result with DOMPurify on each update. Raw HTML in the model
 * output is never rendered (`html: false` escapes it), so the text is safe
 * even where DOMPurify has no DOM (server-side render); in the browser
 * DOMPurify is a second guard. On `done` the editor loads the server's
 * sanitised HTML instead (C7.4).
 */
const markdown = new MarkdownIt({ html: false, linkify: true, breaks: true });

export function renderMarkdown(source: string): string {
    if (source === '') {
        return '';
    }

    const html = markdown.render(source);

    return DOMPurify.isSupported ? DOMPurify.sanitize(html) : html;
}

/**
 * Saved content HTML shown read-only (Dashboard Quick Generate, HLD U1). The
 * server already sanitised it on save (C7.4); DOMPurify is a second guard.
 */
export function sanitizeHtml(html: string): string {
    return DOMPurify.isSupported ? DOMPurify.sanitize(html) : html;
}

/** The typing caret's class (styled by the Output Box, design p9). */
export const TYPING_CARET_CLASS = 'typing-caret';

/**
 * Puts the typing caret (design p9) at the end of the rendered text: inside
 * the last block (paragraph, heading, list item), before its closing tags,
 * so it sits right after the last character. The span is fixed markup added
 * after sanitising, never model output.
 */
export function withTypingCaret(html: string): string {
    const caret = `<span class="${TYPING_CARET_CLASS}" aria-hidden="true"></span>`;

    return html.replace(
        /\s*((?:<\/[a-z][a-z0-9]*>\s*)*)$/i,
        (_match, closing: string) => `${caret}${closing}`,
    );
}
