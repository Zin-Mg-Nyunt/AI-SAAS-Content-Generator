import { describe, expect, it } from 'vitest';
import { firstName, greetingFor } from '@/lib/dashboard';

describe('greetingFor', () => {
    it('greets by the time of day', () => {
        expect(greetingFor(8)).toBe('Good morning');
        expect(greetingFor(12)).toBe('Good afternoon');
        expect(greetingFor(17)).toBe('Good afternoon');
        expect(greetingFor(18)).toBe('Good evening');
    });
});

describe('firstName', () => {
    it('uses the first word of the name', () => {
        expect(firstName('Thiri Aung')).toBe('Thiri');
        expect(firstName('  May  ')).toBe('May');
        expect(firstName('')).toBe('');
    });
});
