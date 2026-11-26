import { describe, expect, it } from 'vitest';
import {
    isCompleteCode,
    normaliseRecoveryCode,
    recoveryCodesText,
} from '@/lib/twoFactor';

describe('isCompleteCode', () => {
    it('accepts exactly six digits', () => {
        expect(isCompleteCode('482195')).toBe(true);
    });

    it('rejects short, long or non-numeric codes', () => {
        expect(isCompleteCode('48219')).toBe(false);
        expect(isCompleteCode('4821950')).toBe(false);
        expect(isCompleteCode('48a195')).toBe(false);
        expect(isCompleteCode('')).toBe(false);
    });
});

describe('normaliseRecoveryCode', () => {
    it('trims surrounding spaces only', () => {
        expect(normaliseRecoveryCode('  7KQ2-9XHD ')).toBe('7KQ2-9XHD');
    });
});

describe('recoveryCodesText', () => {
    it('lists every code under a short explanation', () => {
        const text = recoveryCodesText('Wordcraft', ['7KQ2-9XHD', 'M4TR-2WPA']);

        expect(text).toBe(
            [
                'Wordcraft admin recovery codes',
                '',
                'Each code works once. Use one if you lose access to your authenticator app.',
                '',
                '7KQ2-9XHD',
                'M4TR-2WPA',
                '',
            ].join('\n'),
        );
    });
});
