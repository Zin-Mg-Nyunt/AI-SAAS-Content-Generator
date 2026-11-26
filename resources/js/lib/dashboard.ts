/** "Good morning" / "Good afternoon" / "Good evening" from the visitor's local hour. */
export function greetingFor(hour: number): string {
    if (hour < 12) {
        return 'Good morning';
    }

    return hour < 18 ? 'Good afternoon' : 'Good evening';
}

/** First word of a display name, for the greeting. */
export function firstName(name: string): string {
    return name.trim().split(/\s+/)[0] ?? '';
}

const MINUTE_MS = 60_000;
const HOUR_MS = 60 * MINUTE_MS;
const DAY_MS = 24 * HOUR_MS;

/**
 * "Just now", "12 min ago", "2 h ago", "Yesterday", "3 days ago", then a short
 * date ("Nov 10", or "Nov 10, 2025" in another year). Call it only in the
 * browser (after mount): it depends on the visitor's clock and time zone.
 */
export function relativeTime(iso: string, now: Date): string {
    const then = new Date(iso);
    const elapsed = Math.max(0, now.getTime() - then.getTime());

    if (elapsed < MINUTE_MS) {
        return 'Just now';
    }

    if (elapsed < HOUR_MS) {
        return `${Math.floor(elapsed / MINUTE_MS)} min ago`;
    }

    if (elapsed < DAY_MS) {
        return `${Math.floor(elapsed / HOUR_MS)} h ago`;
    }

    const days = Math.floor(elapsed / DAY_MS);

    if (days === 1) {
        return 'Yesterday';
    }

    if (days < 7) {
        return `${days} days ago`;
    }

    return shortDate(iso, then.getFullYear() !== now.getFullYear());
}

/**
 * "Nov 10" (or "Nov 10, 2025"). With `timeZone` it gives the same text on the
 * server and in the browser, for the first render before `relativeTime`.
 */
export function shortDate(
    iso: string,
    withYear: boolean = false,
    timeZone?: string,
): string {
    return new Intl.DateTimeFormat('en-US', {
        month: 'short',
        day: 'numeric',
        year: withYear ? 'numeric' : undefined,
        timeZone,
    }).format(new Date(iso));
}

/** Output language names (HLD: English / Burmese). */
export const LANGUAGE_LABELS = { en: 'English', my: 'Burmese' } as const;
