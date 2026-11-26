import type { FieldErrors } from '@/lib/auth';
import type { ToneType } from '@/types';

/** What decides whether Generate can run (HLD U1, G-35). Numbers come from the server. */
export type GenerateBlockInput = {
    maintenance: boolean;
    isAdmin: boolean;
    verified: boolean;
    running: boolean;
    available: number;
    cost: number;
};

/**
 * Why Generate is disabled, or null when it can run. First match wins:
 * maintenance (ordinary users only, G-35), unverified, a running generation
 * (one at a time), then not enough credits.
 */
export function generateBlockReason(input: GenerateBlockInput): string | null {
    if (input.maintenance && !input.isAdmin) {
        return 'Generating is paused during maintenance.';
    }

    if (!input.verified) {
        return 'Verify your email to generate';
    }

    if (input.running) {
        return 'A generation is already running';
    }

    if (input.available < input.cost) {
        return "You're out of credits. Buy a pack to continue.";
    }

    return null;
}

export type QuickGenerateFields = {
    templateId: number | null;
    tone: string | null;
    prompt: string;
};

/** Form checks before sending; the server validates again (HLD B2.1). */
export function validateQuickGenerate(
    fields: QuickGenerateFields,
    promptMaxLength: number,
): FieldErrors<QuickGenerateFields> {
    const errors: FieldErrors<QuickGenerateFields> = {};

    if (fields.templateId === null) {
        errors.templateId = 'Choose a template.';
    }

    if (fields.tone === null || parseToneValue(fields.tone) === null) {
        errors.tone = 'Choose a tone.';
    }

    const prompt = fields.prompt.trim();

    if (prompt === '') {
        errors.prompt = 'Enter a prompt or topic.';
    } else if (fields.prompt.length > promptMaxLength) {
        errors.prompt = `Keep the prompt to ${promptMaxLength.toLocaleString('en-US')} characters or fewer.`;
    }

    return errors;
}

/** Tone picker values are "system:3" or "custom:12" (a select needs one string). */
export function toneValue(type: ToneType, id: number): string {
    return `${type}:${id}`;
}

export function parseToneValue(
    value: string,
): { type: ToneType; id: number } | null {
    const match = /^(system|custom):(\d+)$/.exec(value);

    return match ? { type: match[1] as ToneType, id: Number(match[2]) } : null;
}

/** "68 / 2,000". */
export function characterCount(length: number, max: number): string {
    return `${length.toLocaleString('en-US')} / ${max.toLocaleString('en-US')}`;
}
