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

/**
 * Length in characters (code points), as the server's `mb_strlen` counts them,
 * so Burmese text and emoji count the same in the browser and on the server.
 */
export function characterLength(value: string): number {
    return Array.from(value).length;
}

export type ToneFields = {
    name: string;
    sample_content: string;
    description: string;
};

export type ToneFieldLimits = {
    nameMax: number;
    sampleMin: number;
    sampleMax: number;
    descriptionMax: number;
};

/** Custom tone rules (HLD U4); the server validates again. Values are checked trimmed. */
export function validateTone(
    fields: ToneFields,
    limits: ToneFieldLimits,
): Partial<Record<keyof ToneFields, string>> {
    const errors: Partial<Record<keyof ToneFields, string>> = {};
    const name = characterLength(fields.name.trim());
    const sample = characterLength(fields.sample_content.trim());
    const description = characterLength(fields.description.trim());

    if (name === 0) {
        errors.name = 'Give your tone a name.';
    } else if (name > limits.nameMax) {
        errors.name = `Keep the name to ${limits.nameMax} characters or fewer.`;
    }

    if (sample < limits.sampleMin) {
        errors.sample_content = `Add at least ${limits.sampleMin} characters so we can learn your style.`;
    } else if (sample > limits.sampleMax) {
        errors.sample_content = `Keep the sample to ${limits.sampleMax.toLocaleString('en-US')} characters or fewer.`;
    }

    if (description > limits.descriptionMax) {
        errors.description = `Keep the description to ${limits.descriptionMax} characters or fewer.`;
    }

    return errors;
}

/** "21 / 60", "38 / 3,000". */
export function fieldCounter(value: string, max: number): string {
    return `${characterLength(value).toLocaleString('en-US')} / ${max.toLocaleString('en-US')}`;
}
