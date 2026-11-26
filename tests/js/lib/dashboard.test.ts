import { describe, expect, it } from 'vitest';
import {
    firstName,
    greetingFor,
    relativeTime,
    shortDate,
} from '@/lib/dashboard';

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

describe('relativeTime', () => {
    const now = new Date('2026-11-26T10:00:00Z');

    it('counts minutes, hours and days', () => {
        expect(relativeTime('2026-11-26T09:59:40Z', now)).toBe('Just now');
        expect(relativeTime('2026-11-26T09:48:00Z', now)).toBe('12 min ago');
        expect(relativeTime('2026-11-26T08:00:00Z', now)).toBe('2 h ago');
        expect(relativeTime('2026-11-25T09:00:00Z', now)).toBe('Yesterday');
        expect(relativeTime('2026-11-23T09:00:00Z', now)).toBe('3 days ago');
    });

    it('falls back to a short date after a week', () => {
        expect(relativeTime('2026-11-10T12:00:00Z', now)).toBe('Nov 10');
        expect(relativeTime('2025-11-10T12:00:00Z', now)).toBe('Nov 10, 2025');
    });

    it('never shows a future time', () => {
        expect(relativeTime('2026-11-26T10:05:00Z', now)).toBe('Just now');
    });
});

describe('shortDate', () => {
    it('formats in a fixed time zone for the server render', () => {
        expect(shortDate('2026-11-10T23:30:00Z', false, 'UTC')).toBe('Nov 10');
    });
});
