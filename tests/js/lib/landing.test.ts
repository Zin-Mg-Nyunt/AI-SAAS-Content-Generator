import { describe, expect, it } from 'vitest';
import { landingAuthLinks } from '@/lib/landing';
import type { User } from '@/types';

const open = {
    registration_enabled: true,
    maintenance: { enabled: false, message: '' },
};

function user(role: User['role']): User {
    return {
        id: 1,
        name: 'Thiri Aung',
        email: 'thiri@example.com',
        email_verified_at: null,
        role,
        has_password: true,
        has_google: false,
        created_at: '',
        updated_at: '',
    };
}

describe('landingAuthLinks', () => {
    it('sends guests to register from Get Started', () => {
        expect(landingAuthLinks(null, open)).toEqual({
            kind: 'guest',
            login: '/auth?mode=login',
            getStarted: '/auth?mode=register',
            heroPrimary: '/auth?mode=register',
        });
    });

    it('sends guests to login when registration is disabled', () => {
        const links = landingAuthLinks(null, {
            ...open,
            registration_enabled: false,
        });

        expect(links).toMatchObject({ getStarted: '/auth?mode=login' });
    });

    it('sends guests to login while maintenance blocks sign-ups', () => {
        const links = landingAuthLinks(null, {
            registration_enabled: true,
            maintenance: { enabled: true, message: 'Upgrading' },
        });

        expect(links).toMatchObject({ getStarted: '/auth?mode=login' });
    });

    it('offers signed-in users their dashboard and Generate', () => {
        expect(landingAuthLinks(user('user'), open)).toEqual({
            kind: 'signed-in',
            label: 'Go to Dashboard',
            href: '/dashboard',
            heroPrimary: '/generate',
        });
    });

    it('offers admins the admin panel', () => {
        expect(landingAuthLinks(user('admin'), open)).toMatchObject({
            label: 'Admin Panel',
            href: '/admin',
        });
    });
});
