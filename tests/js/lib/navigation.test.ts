import { describe, expect, it } from 'vitest';
import { resolveNavTarget } from '@/lib/navigation';

describe('resolveNavTarget', () => {
    it('keeps the href and is available', () => {
        expect(resolveNavTarget('/dashboard')).toEqual({
            href: '/dashboard',
            available: true,
        });
    });

    it('disables coming-soon pages', () => {
        expect(resolveNavTarget('/generate', true)).toEqual({
            href: '/generate',
            available: false,
        });
    });
});
