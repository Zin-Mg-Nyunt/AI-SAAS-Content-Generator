import type { ContentFilterOption, ContentHistoryFilters } from '@/types';

/**
 * Content History helpers (HLD U3, B4.1): the filter query, the date filter
 * presets (user decision 2026-12-01: Any date, Today, Last 7 days, Last 30
 * days, This month, or a custom range) and the list labels. Dates are the
 * visitor's local calendar days as YYYY-MM-DD.
 */

/** Under the "Changes saved" toast (design p21): edits never cost credits (B4.3). */
export const CONTENT_SAVED_DESCRIPTION = 'No credits used.';

/** Content History toasts and the delete dialog text (design p19). */
export const CONTENT_MESSAGES = {
    deleted: 'Content deleted.',
    deleteTitle: 'Delete this content?',
    deleteBody: (title: string) =>
        `"${title}" will be permanently deleted. The credit used is not refunded and the history entry will show "Content deleted".`,
} as const;

export const EMPTY_FILTERS: ContentHistoryFilters = {
    q: null,
    template: null,
    tone: null,
    from: null,
    to: null,
};

export type DatePreset = 'today' | 'last7' | 'last30' | 'thisMonth';

export const DATE_PRESETS: { value: DatePreset; label: string }[] = [
    { value: 'today', label: 'Today' },
    { value: 'last7', label: 'Last 7 days' },
    { value: 'last30', label: 'Last 30 days' },
    { value: 'thisMonth', label: 'This month' },
];

/** YYYY-MM-DD of a local date. */
export function localDay(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

function daysBefore(now: Date, days: number): Date {
    return new Date(now.getFullYear(), now.getMonth(), now.getDate() - days);
}

/** The inclusive range of a preset, ending today. */
export function presetRange(
    preset: DatePreset,
    now: Date,
): { from: string; to: string } {
    const to = localDay(now);

    switch (preset) {
        case 'today':
            return { from: to, to };
        case 'last7':
            return { from: localDay(daysBefore(now, 6)), to };
        case 'last30':
            return { from: localDay(daysBefore(now, 29)), to };
        case 'thisMonth':
            return {
                from: localDay(new Date(now.getFullYear(), now.getMonth(), 1)),
                to,
            };
    }
}

/** The preset the current range equals, if any. */
export function activePreset(
    filters: Pick<ContentHistoryFilters, 'from' | 'to'>,
    now: Date,
): DatePreset | null {
    for (const { value } of DATE_PRESETS) {
        const range = presetRange(value, now);

        if (range.from === filters.from && range.to === filters.to) {
            return value;
        }
    }

    return null;
}

function dayLabel(day: string): string {
    const [year, month, date] = day.split('-').map(Number);

    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(new Date(year, month - 1, date));
}

/** Text of the date filter button: "Any date", a preset name or the range. */
export function dateFilterLabel(
    filters: Pick<ContentHistoryFilters, 'from' | 'to'>,
    now: Date | null,
    anyLabel: string = 'Any date',
): string {
    if (filters.from === null && filters.to === null) {
        return anyLabel;
    }

    const preset = now ? activePreset(filters, now) : null;

    if (preset) {
        return DATE_PRESETS.find((item) => item.value === preset)!.label;
    }

    if (filters.from && filters.to) {
        return filters.from === filters.to
            ? dayLabel(filters.from)
            : `${dayLabel(filters.from)} – ${dayLabel(filters.to)}`;
    }

    return filters.from
        ? `From ${dayLabel(filters.from)}`
        : `Until ${dayLabel(filters.to!)}`;
}

/** True when a search or any filter is set ("Clear filters" shows). */
export function hasActiveFilters(filters: ContentHistoryFilters): boolean {
    return Object.values(filters).some(
        (value) => value !== null && value !== '',
    );
}

/** The query string for a filter change (empty values left out; page 1). */
export function historyQuery(
    filters: ContentHistoryFilters,
): Record<string, string> {
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries(filters)) {
        const trimmed = typeof value === 'string' ? value.trim() : value;

        if (trimmed) {
            query[key] = trimmed;
        }
    }

    return query;
}

/** "Nothing matches "eid sale" with Template: Promotional Email." (design p18). */
export function noResultsMessage(
    filters: ContentHistoryFilters,
    options: { templates: ContentFilterOption[]; tones: ContentFilterOption[] },
    now: Date | null,
): string {
    const parts: string[] = [];
    const label = (list: ContentFilterOption[], value: string | null) =>
        list.find((option) => option.value === value)?.label ?? value;

    if (filters.template) {
        parts.push(`Template: ${label(options.templates, filters.template)}`);
    }

    if (filters.tone) {
        parts.push(`Tone: ${label(options.tones, filters.tone)}`);
    }

    if (filters.from || filters.to) {
        parts.push(`Date: ${dateFilterLabel(filters, now)}`);
    }

    const conditions = parts.join(', ');

    if (filters.q) {
        return conditions
            ? `Nothing matches "${filters.q}" with ${conditions}.`
            : `Nothing matches "${filters.q}".`;
    }

    return conditions
        ? `Nothing matches ${conditions}.`
        : 'Nothing matches your filters.';
}

/** "Showing 1–20 of 26" (design p16). */
export function showingLabel(
    from: number | null,
    to: number | null,
    total: number,
): string {
    return from === null || to === null
        ? `Showing 0 of ${total}`
        : `Showing ${from}–${to} of ${total}`;
}

const timeFormat = (timeZone?: string) =>
    new Intl.DateTimeFormat('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone,
    });

const dateFormat = (timeZone?: string) =>
    new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone,
    });

/**
 * A row date (design p16): "Today, 14:02", "Yesterday, 09:10" or
 * "22 Nov 2026". Without `now` (server render, before mount) the plain UTC
 * date is used, so the first render matches on both sides.
 */
export function historyDate(iso: string, now: Date | null): string {
    const date = new Date(iso);

    if (now === null) {
        return dateFormat('UTC').format(date);
    }

    const day = localDay(date);

    if (day === localDay(now)) {
        return `Today, ${timeFormat().format(date)}`;
    }

    if (day === localDay(daysBefore(now, 1))) {
        return `Yesterday, ${timeFormat().format(date)}`;
    }

    return dateFormat().format(date);
}

/** "22 Nov 2026, 09:14" (Content Detail, design p20); UTC before mount. */
export function detailDate(iso: string, local: boolean): string {
    const timeZone = local ? undefined : 'UTC';
    const date = new Date(iso);

    return `${dateFormat(timeZone).format(date)}, ${timeFormat(timeZone).format(date)}`;
}
