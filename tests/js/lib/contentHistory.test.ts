import { describe, expect, it } from 'vitest';
import {
    EMPTY_FILTERS,
    activePreset,
    dateFilterLabel,
    detailDate,
    hasActiveFilters,
    historyDate,
    historyQuery,
    localDay,
    noResultsMessage,
    presetRange,
    showingLabel,
} from '@/lib/contentHistory';

// Local time: 1 Dec 2026, 15:00 (a Tuesday).
const now = new Date(2026, 11, 1, 15, 0);

describe('date presets (HLD U3, user decision 2026-12-01)', () => {
    it('builds inclusive ranges ending today', () => {
        expect(presetRange('today', now)).toEqual({
            from: '2026-12-01',
            to: '2026-12-01',
        });
        expect(presetRange('last7', now)).toEqual({
            from: '2026-11-25',
            to: '2026-12-01',
        });
        expect(presetRange('last30', now)).toEqual({
            from: '2026-11-02',
            to: '2026-12-01',
        });
        expect(presetRange('thisMonth', now)).toEqual({
            from: '2026-12-01',
            to: '2026-12-01',
        });
    });

    it('recognises a preset range and labels the button', () => {
        const last7 = presetRange('last7', now);

        expect(activePreset(last7, now)).toBe('last7');
        expect(dateFilterLabel({ from: null, to: null }, now)).toBe('Any date');
        expect(dateFilterLabel(last7, now)).toBe('Last 7 days');
        expect(
            dateFilterLabel({ from: '2026-11-10', to: '2026-11-20' }, now),
        ).toBe('10 Nov 2026 – 20 Nov 2026');
        expect(dateFilterLabel({ from: '2026-11-10', to: null }, now)).toBe(
            'From 10 Nov 2026',
        );
    });

    it('formats local days', () => {
        expect(localDay(new Date(2026, 0, 5))).toBe('2026-01-05');
    });
});

describe('filter query and labels', () => {
    it('drops empty values and trims the search', () => {
        expect(
            historyQuery({
                ...EMPTY_FILTERS,
                q: '  cold brew ',
                tone: 'system:casual',
                template: '',
            }),
        ).toEqual({ q: 'cold brew', tone: 'system:casual' });
    });

    it('knows when filters are active', () => {
        expect(hasActiveFilters(EMPTY_FILTERS)).toBe(false);
        expect(hasActiveFilters({ ...EMPTY_FILTERS, from: '2026-11-01' })).toBe(
            true,
        );
    });

    it('describes an empty result like the design (p18)', () => {
        const options = {
            templates: [
                {
                    value: 'promotional-email',
                    label: 'Promotional Email',
                    available: true,
                },
            ],
            tones: [],
        };

        expect(
            noResultsMessage(
                {
                    ...EMPTY_FILTERS,
                    q: 'eid sale',
                    template: 'promotional-email',
                },
                options,
                now,
            ),
        ).toBe('Nothing matches "eid sale" with Template: Promotional Email.');
        expect(
            noResultsMessage({ ...EMPTY_FILTERS, q: 'x' }, options, now),
        ).toBe('Nothing matches "x".');
        expect(
            noResultsMessage(
                { ...EMPTY_FILTERS, template: 'promotional-email' },
                options,
                now,
            ),
        ).toBe('Nothing matches Template: Promotional Email.');
    });

    it('shows the page range', () => {
        expect(showingLabel(1, 20, 26)).toBe('Showing 1–20 of 26');
        expect(showingLabel(null, null, 0)).toBe('Showing 0 of 0');
    });
});

describe('dates (design p16, p20)', () => {
    it('says Today or Yesterday with the time, else the date', () => {
        expect(
            historyDate(new Date(2026, 11, 1, 14, 2).toISOString(), now),
        ).toBe('Today, 14:02');
        expect(
            historyDate(new Date(2026, 10, 30, 9, 5).toISOString(), now),
        ).toBe('Yesterday, 09:05');
        expect(historyDate(new Date(2026, 10, 22, 9).toISOString(), now)).toBe(
            '22 Nov 2026',
        );
    });

    it('uses UTC before mount so server and browser agree', () => {
        expect(historyDate('2026-11-22T23:30:00Z', null)).toBe('22 Nov 2026');
        expect(detailDate('2026-11-22T09:14:00Z', false)).toBe(
            '22 Nov 2026, 09:14',
        );
    });
});
