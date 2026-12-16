import { describe, expect, it } from 'vitest';
import {
    canConfirmDeletion,
    creditsLabel,
    memberSince,
    settingsTabUrl,
    validateEmailChange,
    validateName,
    validatePasswordChange,
    visibleSettingsTabs,
} from '@/lib/settings';

describe('visibleSettingsTabs', () => {
    it('shows Two-Factor to admins only and Delete Account to users only', () => {
        const ids = (isAdmin: boolean) =>
            visibleSettingsTabs(isAdmin).map((tab) => tab.id);

        expect(ids(false)).toEqual([
            'profile',
            'email',
            'password',
            'appearance',
            'delete-account',
        ]);
        expect(ids(true)).toEqual([
            'profile',
            'email',
            'password',
            'appearance',
            'two-factor',
        ]);
    });
});

describe('settingsTabUrl', () => {
    it('sets the tab and keeps other query values', () => {
        expect(
            settingsTabUrl(
                '/dev/ui/settings?as=user&state=email-pending',
                'email',
            ),
        ).toBe('/dev/ui/settings?as=user&state=email-pending&tab=email');
        expect(settingsTabUrl('/dev/ui/settings?tab=profile', 'password')).toBe(
            '/dev/ui/settings?tab=password',
        );
    });
});

describe('settings rules', () => {
    it('requires a name', () => {
        expect(validateName('  ')).toEqual({ name: 'Enter your name.' });
        expect(validateName('Thiri')).toEqual({});
    });

    it('needs a valid, different email', () => {
        expect(
            validateEmailChange('not-an-email', 'a@example.com').email,
        ).toBeDefined();
        expect(validateEmailChange('A@Example.com', 'a@example.com')).toEqual({
            email: 'This is already your email address.',
        });
        expect(validateEmailChange('new@example.com', 'a@example.com')).toEqual(
            {},
        );
    });

    it('needs the current password and a valid new one', () => {
        expect(
            validatePasswordChange({
                current_password: '',
                password: 'short',
                password_confirmation: 'other',
            }),
        ).toEqual({
            current_password: 'Enter your current password.',
            password: 'Use at least 8 characters.',
            password_confirmation: "Passwords don't match.",
        });
        expect(
            validatePasswordChange({
                current_password: 'old-secret',
                password: 'new-secret-1',
                password_confirmation: 'new-secret-1',
            }),
        ).toEqual({});
    });

    it('formats the member-since date in UTC', () => {
        expect(memberSince('2026-10-12T23:30:00Z')).toBe('12 Oct 2026');
    });
});

describe('canConfirmDeletion', () => {
    const empty = { password: '', confirmation: '', code: '' };

    it('needs the exact word DELETE', () => {
        const needs = { password: false, code: false };

        expect(
            canConfirmDeletion({ ...empty, confirmation: 'DELETE' }, needs),
        ).toBe(true);
        expect(
            canConfirmDeletion({ ...empty, confirmation: 'delete' }, needs),
        ).toBe(false);
        expect(
            canConfirmDeletion({ ...empty, confirmation: 'DELE' }, needs),
        ).toBe(false);
    });

    it('needs the password for password users', () => {
        const needs = { password: true, code: false };

        expect(
            canConfirmDeletion({ ...empty, confirmation: 'DELETE' }, needs),
        ).toBe(false);
        expect(
            canConfirmDeletion(
                { ...empty, confirmation: 'DELETE', password: 'secret' },
                needs,
            ),
        ).toBe(true);
    });

    it('needs a 6-digit code for admins', () => {
        const needs = { password: true, code: true };
        const base = { password: 'secret', confirmation: 'DELETE' };

        expect(canConfirmDeletion({ ...base, code: '12345' }, needs)).toBe(
            false,
        );
        expect(canConfirmDeletion({ ...base, code: '12345a' }, needs)).toBe(
            false,
        );
        expect(canConfirmDeletion({ ...base, code: '482915' }, needs)).toBe(
            true,
        );
    });
});

describe('creditsLabel', () => {
    it('uses the singular for one credit', () => {
        expect(creditsLabel(1)).toBe('1 credit');
        expect(creditsLabel(37)).toBe('37 credits');
        expect(creditsLabel(1200)).toBe('1,200 credits');
    });
});
