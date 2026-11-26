import { describe, expect, it } from 'vitest';
import {
    canCreateTone,
    firstLine,
    toneCounter,
    toneUpdatedDate,
} from '@/lib/tones';

describe('firstLine', () => {
    it('returns the first non-empty line, trimmed', () => {
        expect(firstLine('\n  Good mornings start here.  \nSecond line')).toBe(
            'Good mornings start here.',
        );
        expect(firstLine('One line only')).toBe('One line only');
        expect(firstLine('   \n  ')).toBe('');
    });
});

describe('tone limit', () => {
    it('shows the counter and blocks creating at the limit', () => {
        expect(toneCounter(2, 20)).toBe('2 / 20');
        expect(canCreateTone(19, 20)).toBe(true);
        expect(canCreateTone(20, 20)).toBe(false);
    });
});

describe('toneUpdatedDate', () => {
    it('formats in UTC as day month year', () => {
        expect(toneUpdatedDate('2026-11-20T23:30:00Z')).toBe('20 Nov 2026');
    });
});
