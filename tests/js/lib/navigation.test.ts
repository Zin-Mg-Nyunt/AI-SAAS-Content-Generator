import { describe, expect, it } from 'vitest';
import { resolveNavTarget } from '@/lib/navigation';

describe('resolveNavTarget', () => {
    it('keeps the real href when no preview routes are shared', () => {
        expect(resolveNavTarget('/dashboard')).toEqual({
            href: '/dashboard',
            available: true,
        });
    });

    it('disables coming-soon pages outside the preview', () => {
        expect(resolveNavTarget('/generate', true)).toEqual({
            href: '/generate',
            available: false,
        });
    });

    it('links to the preview page when one exists', () => {
        expect(
            resolveNavTarget('/generate', true, {
                '/generate': '/dev/ui/generate',
            }),
        ).toEqual({ href: '/dev/ui/generate', available: true });
    });

    it('disables pages without a preview, even if they are built', () => {
        expect(
            resolveNavTarget('/dashboard', false, {
                '/generate': '/dev/ui/generate',
            }),
        ).toEqual({ href: '/dashboard', available: false });
    });

    it('resolves wayfinder route objects by their url', () => {
        expect(
            resolveNavTarget({ url: '/dashboard', method: 'get' }, false, {
                '/dashboard': '/dev/ui/dashboard',
            }),
        ).toEqual({ href: '/dev/ui/dashboard', available: true });
    });

    it('matches the path and keeps the query string', () => {
        expect(
            resolveNavTarget('/auth?mode=register&intended=/billing', false, {
                '/auth': '/dev/ui/auth',
            }),
        ).toEqual({
            href: '/dev/ui/auth?mode=register&intended=/billing',
            available: true,
        });
    });

    it('disables a link with a query string when its path has no preview', () => {
        expect(
            resolveNavTarget('/auth?mode=login', false, {
                '/generate': '/dev/ui/generate',
            }),
        ).toEqual({ href: '/auth?mode=login', available: false });
    });
});
