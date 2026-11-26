import { describe, expect, it } from 'vitest';
import {
    memberSince,
    settingsTabUrl,
    validateEmailChange,
    validateName,
    validatePasswordChange,
    visibleSettingsTabs,
} from '@/lib/settings';

describe('visibleSettingsTabs', () => {
    it('shows Two-Factor to admins only', () => {
        const ids = (isAdmin: boolean) =>
            visibleSettingsTabs(isAdmin).map((tab) => tab.id);

        expect(ids(false)).toEqual([
            'profile',
            'email',
            'password',
            'appearance',
            'delete-account',
        ]);
        expect(ids(true)).toContain('two-factor');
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
