import { describe, expect, it } from 'vitest';
import { normaliseLinkUrl } from '@/lib/richEditor';

describe('normaliseLinkUrl (HLD U3a link tool)', () => {
    it('accepts web and mail addresses, adding https:// to a bare domain', () => {
        expect(normaliseLinkUrl('https://example.com/a')).toBe(
            'https://example.com/a',
        );
        expect(normaliseLinkUrl('  shwecafe.com ')).toBe(
            'https://shwecafe.com/',
        );
        expect(normaliseLinkUrl('mailto:hi@example.com')).toBe(
            'mailto:hi@example.com',
        );
    });

    it('refuses unsafe or meaningless addresses', () => {
        expect(normaliseLinkUrl('javascript:alert(1)')).toBeNull();
        expect(normaliseLinkUrl('data:text/html,hi')).toBeNull();
        expect(normaliseLinkUrl('not a link')).toBeNull();
        expect(normaliseLinkUrl('word')).toBeNull();
        expect(normaliseLinkUrl('')).toBeNull();
    });
});
