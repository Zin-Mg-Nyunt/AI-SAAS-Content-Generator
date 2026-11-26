import { describe, expect, it } from 'vitest';
import { authHeading, authModeUrl } from '@/lib/auth';

describe('authModeUrl', () => {
    it('switches the mode and keeps the intended page', () => {
        expect(
            authModeUrl('/auth?mode=login&intended=%2Fgenerate', 'register'),
        ).toBe('/auth?mode=register&intended=%2Fgenerate');
    });

    it('drops the preview state and keeps the preview path', () => {
        expect(authModeUrl('/dev/ui/auth?state=login-invalid', 'forgot')).toBe(
            '/dev/ui/auth?mode=forgot',
        );
    });
});

describe('authHeading', () => {
    it('mentions the signup bonus when registering', () => {
        expect(
            authHeading('register', { signupBonus: 20, email: null }).subtitle,
        ).toBe('Get 20 free credits after you verify your email.');
    });

    it('names the account when choosing a new password', () => {
        expect(
            authHeading('reset', {
                signupBonus: 20,
                email: 'thiri@example.com',
            }).subtitle,
        ).toContain('For thiri@example.com.');
    });
});
