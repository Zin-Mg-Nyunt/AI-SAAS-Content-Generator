import { describe, expect, it } from 'vitest';
import {
    imageError,
    isHttpsUrl,
    maintenanceMessageError,
    validateCredits,
    validateEmailSettings,
    validateGeneral,
} from '@/lib/adminSettings';
import type { GeneralFields } from '@/lib/adminSettings';

const general: GeneralFields = {
    site_name: 'Wordcraft',
    description: '',
    support_email: '',
    social: {
        facebook: '',
        instagram: '',
        x: '',
        linkedin: '',
        youtube: '',
        tiktok: '',
    },
};

describe('admin settings validation', () => {
    it('accepts empty optional fields and only https social links', () => {
        expect(validateGeneral(general)).toEqual({});
        expect(isHttpsUrl('https://youtube.com/@wordcraft')).toBe(true);
        expect(isHttpsUrl('http://youtube.com')).toBe(false);
        expect(isHttpsUrl('javascript:alert(1)')).toBe(false);
        expect(
            validateGeneral({
                ...general,
                support_email: 'nope',
                social: { ...general.social, youtube: 'youtube wordcraft' },
            }),
        ).toEqual({
            support_email: 'Enter a valid email address.',
            youtube: 'YouTube: enter a full URL starting with https://',
        });
    });

    it('requires whole credit numbers', () => {
        expect(
            validateCredits({ signup_bonus: '0', generation_cost: '1' }),
        ).toEqual({});
        expect(
            Object.keys(
                validateCredits({ signup_bonus: '-1', generation_cost: '0' }),
            ),
        ).toEqual(['signup_bonus', 'generation_cost']);
    });

    it('requires a sender name and a valid sender address', () => {
        expect(
            Object.keys(
                validateEmailSettings({ from_name: ' ', from_address: 'x' }),
            ),
        ).toEqual(['from_name', 'from_address']);
        expect(
            validateEmailSettings({
                from_name: 'Wordcraft',
                from_address: 'no-reply@wordcraft.example',
            }),
        ).toEqual({});
    });

    it('needs a maintenance message only while the mode is on', () => {
        expect(maintenanceMessageError(' ', false)).toBeUndefined();
        expect(maintenanceMessageError(' ', true)).toBeDefined();
        expect(maintenanceMessageError('a'.repeat(301), false)).toBeDefined();
    });

    it('checks image type, size in bytes and pixel size', () => {
        expect(imageError('logo', 'image/svg+xml', null)).toBeDefined();
        expect(imageError('logo', 'image/gif', null)).toBeDefined();
        expect(
            imageError('logo', 'image/jpeg', { width: 256, height: 256 }),
        ).toBeUndefined();
        expect(
            imageError('logo', 'image/webp', { width: 300, height: 300 }),
        ).toBeUndefined();
        expect(
            imageError('logo', 'image/png', { width: 128, height: 128 }),
        ).toBeDefined();
        expect(
            imageError(
                'logo',
                'image/png',
                { width: 256, height: 256 },
                3_000_000,
            ),
        ).toBe(
            'File is too large. PNG, JPG or WebP, at least 256 px, up to 2 MB.',
        );
        expect(
            imageError('favicon', 'image/png', { width: 32, height: 32 }),
        ).toBeUndefined();
        expect(imageError('favicon', 'image/jpeg', null)).toBeDefined();
    });
});
