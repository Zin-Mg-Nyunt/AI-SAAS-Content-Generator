import { afterEach, describe, expect, it, vi } from 'vitest';
import { readViewMode, writeViewMode } from '@/composables/useViewMode';

function stubStorage(): void {
    const store = new Map<string, string>();

    vi.stubGlobal('window', {
        localStorage: {
            getItem: (key: string) => store.get(key) ?? null,
            setItem: (key: string, value: string) => store.set(key, value),
        },
    });
}

afterEach(() => vi.unstubAllGlobals());

describe('admin list or card view', () => {
    it('defaults to list and remembers one choice per page', () => {
        stubStorage();

        expect(readViewMode('templates')).toBe('list');
        writeViewMode('templates', 'card');
        expect(readViewMode('templates')).toBe('card');
        expect(readViewMode('tones')).toBe('list');
    });

    it('still works when storage is blocked', () => {
        vi.stubGlobal('window', {
            get localStorage(): never {
                throw new Error('blocked');
            },
        });

        expect(() => writeViewMode('tones', 'card')).not.toThrow();
        expect(readViewMode('tones')).toBe('list');
    });
});
