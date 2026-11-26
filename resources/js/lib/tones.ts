/** First non-empty line of a tone sample, for the "Sample (first line)" column. */
export function firstLine(sample: string): string {
    return (
        sample
            .split(/\r?\n/)
            .map((line) => line.trim())
            .find((line) => line !== '') ?? ''
    );
}

/** "2 / 20". */
export function toneCounter(count: number, max: number): string {
    return `${count} / ${max}`;
}

/** HLD U4: at the limit, Create is disabled with an explanation. */
export function canCreateTone(count: number, max: number): boolean {
    return count < max;
}

/**
 * "20 Nov 2026". Formatted in UTC so the server render and the browser give
 * the same text (no hydration mismatch); a date is enough precision here.
 */
export function toneUpdatedDate(iso: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(iso));
}
