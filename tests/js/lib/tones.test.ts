import { describe, expect, it } from 'vitest';
import {
    canCreateTone,
    characterLength,
    fieldCounter,
    firstLine,
    toneCounter,
    toneUpdatedDate,
    validateTone,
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

const limits = {
    nameMax: 60,
    sampleMin: 50,
    sampleMax: 3000,
    descriptionMax: 300,
};
const validTone = {
    name: 'Shwe Café brand voice',
    sample_content:
        'Good mornings start here — slow-brewed, Shan-grown, and made with care.',
    description: '',
};

describe('validateTone', () => {
    it('accepts a valid tone with an empty description', () => {
        expect(validateTone(validTone, limits)).toEqual({});
    });

    it('requires a name and enough sample text', () => {
        expect(
            validateTone(
                { ...validTone, name: '   ', sample_content: 'Too short.' },
                limits,
            ),
        ).toEqual({
            name: 'Give your tone a name.',
            sample_content:
                'Add at least 50 characters so we can learn your style.',
        });
    });

    it('enforces the maximum lengths', () => {
        expect(
            validateTone(
                {
                    name: 'n'.repeat(61),
                    sample_content: 's'.repeat(3001),
                    description: 'd'.repeat(301),
                },
                limits,
            ),
        ).toEqual({
            name: 'Keep the name to 60 characters or fewer.',
            sample_content: 'Keep the sample to 3,000 characters or fewer.',
            description: 'Keep the description to 300 characters or fewer.',
        });
    });

    it('counts characters, not UTF-16 units', () => {
        expect(characterLength('😀😀')).toBe(2);
        expect(fieldCounter('😀'.repeat(21), 60)).toBe('21 / 60');
        expect(fieldCounter('', 3000)).toBe('0 / 3,000');
    });
});
