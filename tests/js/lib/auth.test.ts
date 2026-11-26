import { describe, expect, it } from 'vitest';
import {
    authHeading,
    authModeUrl,
    validateLogin,
    validateRegister,
} from '@/lib/auth';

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

describe('validateLogin', () => {
    it('accepts an email and password', () => {
        expect(
            validateLogin({ email: 'thiri@example.com', password: 'secret' }),
        ).toEqual({});
    });

    it('requires both fields and a valid email', () => {
        expect(validateLogin({ email: '', password: '' })).toEqual({
            email: 'Email is required.',
            password: 'Password is required.',
        });
        expect(validateLogin({ email: 'nope', password: 'x' })).toEqual({
            email: 'Enter a valid email address.',
        });
    });
});

describe('validateRegister', () => {
    const valid = {
        name: 'Thiri Aung',
        email: 'thiri@example.com',
        password: 'correct horse',
        password_confirmation: 'correct horse',
        terms: true,
    };

    it('accepts a complete registration', () => {
        expect(validateRegister(valid)).toEqual({});
    });

    it('requires every field and the terms', () => {
        expect(
            validateRegister({
                name: ' ',
                email: '',
                password: '',
                password_confirmation: '',
                terms: false,
            }),
        ).toEqual({
            name: 'Name is required.',
            email: 'Email is required.',
            password: 'Password is required.',
            terms: 'Accept the Terms of Service and Privacy Policy to continue.',
        });
    });

    it('enforces the 8-character minimum and matching confirmation', () => {
        expect(
            validateRegister({
                ...valid,
                password: 'short',
                password_confirmation: 'shorter',
            }),
        ).toEqual({
            password: 'Use at least 8 characters.',
            password_confirmation: "Passwords don't match.",
        });
    });
});
