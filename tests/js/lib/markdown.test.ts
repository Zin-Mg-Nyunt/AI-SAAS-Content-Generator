import { describe, expect, it } from 'vitest';
import { renderMarkdown, withTypingCaret } from '@/lib/markdown';

describe('renderMarkdown (HLD C1 streaming render)', () => {
    it('renders headings, emphasis and lists', () => {
        const html = renderMarkdown('# Title\n\n**Bold** text\n\n- one\n- two');

        expect(html).toContain('<h1>Title</h1>');
        expect(html).toContain('<strong>Bold</strong>');
        expect(html).toContain('<li>one</li>');
    });

    it('never renders raw HTML from the model output', () => {
        const html = renderMarkdown(
            'Hi <script>alert(1)</script> <img src=x onerror=alert(1)>',
        );

        expect(html).not.toContain('<script');
        expect(html).not.toContain('<img');
        expect(html).toContain('&lt;script&gt;');
    });

    it('renders partial Markdown while it streams in', () => {
        expect(renderMarkdown('## Head')).toContain('<h2>Head</h2>');
        expect(renderMarkdown('- item one\n- ite')).toContain('<li>ite</li>');
        expect(renderMarkdown('')).toBe('');
    });
});

describe('withTypingCaret (design p9)', () => {
    const caret = '<span class="typing-caret" aria-hidden="true"></span>';

    it('puts the caret right after the last character of a paragraph', () => {
        expect(withTypingCaret(renderMarkdown('Hello world')).trim()).toBe(
            `<p>Hello world${caret}</p>`,
        );
    });

    it('puts the caret inside the last list item, not after the list', () => {
        expect(
            withTypingCaret(renderMarkdown('- one\n- two')).replace(/\s+/g, ''),
        ).toBe(`<ul><li>one</li><li>two${caret.replace(/\s+/g, '')}</li></ul>`);
    });

    it('puts the caret inside the last heading', () => {
        expect(withTypingCaret(renderMarkdown('# Title')).trim()).toBe(
            `<h1>Title${caret}</h1>`,
        );
    });
});
