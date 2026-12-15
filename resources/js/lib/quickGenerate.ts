import type { FieldErrors } from '@/lib/auth';
import { GENERATION_MESSAGES } from '@/lib/generationState';
import type {
    LengthChoice,
    ModelChoice,
    OutputLanguage,
    OutputLength,
    ToneType,
} from '@/types';

/** What decides whether Generate can run (HLD U1, G-35). Numbers come from the server. */
export type GenerateBlockInput = {
    maintenance: boolean;
    isAdmin: boolean;
    verified: boolean;
    /** The user has an active generation, or the start request is on its way (D-028). */
    running: boolean;
    available: number;
    cost: number;
};

/**
 * Why Generate is disabled, or null when it can run. First match wins:
 * maintenance (ordinary users only, G-35), unverified, the user's active
 * generation (one per user, any connection state: D-028), then not enough
 * credits.
 */
export function generateBlockReason(input: GenerateBlockInput): string | null {
    if (input.maintenance && !input.isAdmin) {
        return 'Generating is paused during maintenance.';
    }

    if (!input.verified) {
        return 'Verify your email to generate';
    }

    if (input.running) {
        return GENERATION_MESSAGES.alreadyRunning;
    }

    if (input.available < input.cost) {
        return "You're out of credits. Buy a pack to continue.";
    }

    return null;
}

export type QuickGenerateFields = {
    templateId: number | null;
    tone: string | null;
    modelId: number | null;
    outputLength: OutputLength;
    prompt: string;
};

export const LENGTH_LABELS: Record<OutputLength, string> = {
    short: 'Short',
    medium: 'Medium',
    long: 'Long',
};

/** Keeps the chosen length when the template offers it, else Medium, which every template has. */
export function lengthFor(
    current: OutputLength,
    choices: LengthChoice[],
): OutputLength {
    return choices.some((choice) => choice.value === current)
        ? current
        : 'medium';
}

/** Why a model can't be picked right now, or null when it can (D-069). */
export function modelUnavailableNote(
    model: ModelChoice,
    language: OutputLanguage,
): string | null {
    if (!model.languages.includes(language)) {
        return 'Not available for this output language';
    }

    if (model.unavailable === 'quota') {
        return 'Daily limit reached';
    }

    return model.unavailable === 'cooldown' ? 'Temporarily unavailable' : null;
}

/** The message under the picker when no usable model is chosen; one is required (D-070). */
export function modelError(
    modelId: number | null,
    models: ModelChoice[],
    language: OutputLanguage,
): string | undefined {
    if (models.length === 0) {
        return 'No AI model is available right now. Please try again later.';
    }

    const model = models.find((choice) => choice.id === modelId);

    if (!model) {
        return 'Choose an AI model.';
    }

    const note = modelUnavailableNote(model, language);

    return note === null ? undefined : `${note}. Choose another model.`;
}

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

/**
 * Maps server validation errors for `POST /generations` (snake_case request
 * keys, HLD B2.1) onto the form fields; unknown keys are dropped.
 */
export function generationRequestErrors(
    errors: Record<string, string> | undefined,
): FieldErrors<QuickGenerateFields> {
    const fields: FieldErrors<QuickGenerateFields> = {};

    if (!errors) {
        return fields;
    }

    fields.templateId = errors.template_id;
    fields.prompt = errors.prompt;
    fields.modelId = errors.model_id;
    fields.outputLength = errors.output_length;
    fields.tone = errors.tone_id ?? errors.tone_type;

    return Object.fromEntries(
        Object.entries(fields).filter(([, message]) => Boolean(message)),
    ) as FieldErrors<QuickGenerateFields>;
}
