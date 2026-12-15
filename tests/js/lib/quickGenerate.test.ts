import { describe, expect, it } from 'vitest';
import {
    characterCount,
    generateBlockReason,
    generationRequestErrors,
    lengthFor,
    modelError,
    modelUnavailableNote,
    parseToneValue,
    toneValue,
    validateQuickGenerate,
} from '@/lib/quickGenerate';

import type { ModelChoice } from '@/types';

const ready = {
    maintenance: false,
    isAdmin: false,
    verified: true,
    running: false,
    available: 37,
    cost: 1,
};

describe('generateBlockReason', () => {
    it('allows generating when nothing blocks it', () => {
        expect(generateBlockReason(ready)).toBeNull();
    });

    it('blocks ordinary users during maintenance but not admins (G-35)', () => {
        expect(generateBlockReason({ ...ready, maintenance: true })).toBe(
            'Generating is paused during maintenance.',
        );
        expect(
            generateBlockReason({ ...ready, maintenance: true, isAdmin: true }),
        ).toBeNull();
    });

    it('asks unverified users to verify first', () => {
        expect(
            generateBlockReason({ ...ready, verified: false, available: 0 }),
        ).toBe('Verify your email to generate');
    });

    it('allows one running generation at a time', () => {
        expect(generateBlockReason({ ...ready, running: true })).toBe(
            'A generation is already running.',
        );
    });

    it('blocks when credits are below the cost', () => {
        expect(generateBlockReason({ ...ready, available: 0 })).toBe(
            "You're out of credits. Buy a pack to continue.",
        );
        expect(
            generateBlockReason({ ...ready, available: 1, cost: 2 }),
        ).not.toBeNull();
    });
});

describe('validateQuickGenerate', () => {
    const valid = {
        templateId: 1,
        tone: 'system:1',
        modelId: null,
        outputLength: 'medium' as const,
        prompt: 'Weekend brunch',
    };

    it('accepts a complete form', () => {
        expect(validateQuickGenerate(valid, 2000)).toEqual({});
    });

    it('requires a template, a tone and a prompt', () => {
        expect(
            validateQuickGenerate(
                {
                    templateId: null,
                    tone: null,
                    modelId: null,
                    outputLength: 'medium',
                    prompt: '   ',
                },
                2000,
            ),
        ).toEqual({
            templateId: 'Choose a template.',
            tone: 'Choose a tone.',
            prompt: 'Enter a prompt or topic.',
        });
    });

    it('limits the prompt length', () => {
        expect(
            validateQuickGenerate({ ...valid, prompt: 'a'.repeat(2001) }, 2000)
                .prompt,
        ).toBe('Keep the prompt to 2,000 characters or fewer.');
        expect(
            validateQuickGenerate({ ...valid, prompt: 'a'.repeat(2000) }, 2000),
        ).toEqual({});
    });
});

describe('AI model choice (D-069)', () => {
    const choice = (over: Partial<ModelChoice>): ModelChoice => ({
        id: 1,
        name: 'gemini-x',
        description: null,
        languages: ['en', 'my'],
        unavailable: null,
        ...over,
    });
    const main = choice({});

    it('says why a model cannot be used', () => {
        expect(modelUnavailableNote(main, 'my')).toBeNull();
        expect(
            modelUnavailableNote({ ...main, languages: ['en'] }, 'my'),
        ).toContain('language');
        expect(
            modelError(1, [{ ...main, unavailable: 'cooldown' }], 'en'),
        ).toBe('Temporarily unavailable. Choose another model.');
        expect(modelError(9, [main], 'en')).toBe('Choose an AI model.');
        expect(modelError(1, [main], 'en')).toBeUndefined();
        expect(modelError(null, [main], 'en')).toBe('Choose an AI model.');
        expect(modelError(null, [], 'en')).toContain('No AI model');
    });
});

describe('output length (D-071)', () => {
    it('keeps the chosen length only when the template offers it', () => {
        const blog = [
            { value: 'medium' as const, amount: '600 words' },
            { value: 'long' as const, amount: '1,000 words' },
        ];

        expect(lengthFor('long', blog)).toBe('long');
        expect(lengthFor('short', blog)).toBe('medium');
    });
});

describe('tone values', () => {
    it('round-trips system and custom tones', () => {
        expect(parseToneValue(toneValue('system', 3))).toEqual({
            type: 'system',
            id: 3,
        });
        expect(parseToneValue(toneValue('custom', 12))).toEqual({
            type: 'custom',
            id: 12,
        });
    });

    it('rejects anything else', () => {
        expect(parseToneValue('other:1')).toBeNull();
        expect(parseToneValue('system:')).toBeNull();
    });
});

describe('characterCount', () => {
    it('formats the counter', () => {
        expect(characterCount(68, 2000)).toBe('68 / 2,000');
    });
});

describe('generationRequestErrors', () => {
    it('maps server request keys onto form fields', () => {
        expect(
            generationRequestErrors({
                template_id: 'Pick a template.',
                prompt: 'Too long.',
                tone_id: 'Pick a tone.',
                language: 'ignored',
            }),
        ).toEqual({
            templateId: 'Pick a template.',
            prompt: 'Too long.',
            tone: 'Pick a tone.',
        });
        expect(generationRequestErrors(undefined)).toEqual({});
    });
});
