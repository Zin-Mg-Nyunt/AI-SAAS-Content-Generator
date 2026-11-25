import { describe, expect, it } from 'vitest';
import {
    filterTemplatesByCategory,
    landingAuthLinks,
    pricingCta,
    templateHref,
} from '@/lib/landing';
import type { TemplateSummary, User } from '@/types';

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

function template(id: number, categoryId: number): TemplateSummary {
    return {
        id,
        slug: `template-${id}`,
        name: `Template ${id}`,
        description: '',
        icon: 'FileText',
        category_id: categoryId,
        category_name: `Category ${categoryId}`,
    };
}

describe('filterTemplatesByCategory', () => {
    const templates = [template(1, 1), template(2, 2), template(3, 1)];

    it('returns every template when no category is selected', () => {
        expect(filterTemplatesByCategory(templates, null)).toEqual(templates);
    });

    it('keeps only the selected category, in order', () => {
        expect(
            filterTemplatesByCategory(templates, 1).map((t) => t.id),
        ).toEqual([1, 3]);
    });

    it('returns nothing for a category without templates', () => {
        expect(filterTemplatesByCategory(templates, 9)).toEqual([]);
    });
});

describe('templateHref', () => {
    it('sends signed-in visitors straight to Generate', () => {
        expect(templateHref(user('user'), 'blog-outline')).toBe(
            '/generate?template=blog-outline',
        );
    });

    it('sends guests to login with Generate as the intended page', () => {
        expect(templateHref(null, 'blog-outline')).toBe(
            '/auth?mode=login&intended=%2Fgenerate%3Ftemplate%3Dblog-outline',
        );
    });
});

describe('pricingCta', () => {
    const maintenance = {
        registration_enabled: true,
        maintenance: { enabled: true, message: 'Upgrading' },
    };

    it('disables buying for everyone during maintenance', () => {
        const disabled = {
            kind: 'disabled',
            label: 'Purchases are paused during maintenance',
        };

        expect(pricingCta(null, maintenance, 2)).toEqual(disabled);
        expect(pricingCta(user('admin'), maintenance, 2)).toEqual(disabled);
    });

    it('sends guests to register with Billing as the intended page', () => {
        expect(pricingCta(null, open, 2)).toEqual({
            kind: 'link',
            label: 'Get Started',
            href: '/auth?mode=register&intended=%2Fbilling%3Fpackage%3D2',
        });
    });

    it('sends guests to login when registration is disabled', () => {
        expect(
            pricingCta(null, { ...open, registration_enabled: false }, 2),
        ).toMatchObject({
            href: '/auth?mode=login&intended=%2Fbilling%3Fpackage%3D2',
        });
    });

    it('asks unverified users to verify their email first', () => {
        expect(pricingCta(user('user'), open, 2)).toEqual({
            kind: 'verify-email',
            label: 'Buy Credits',
        });
    });

    it('sends verified users to Billing with the package selected', () => {
        const verified = {
            ...user('user'),
            email_verified_at: '2026-11-01T00:00:00Z',
        };

        expect(pricingCta(verified, open, 2)).toEqual({
            kind: 'link',
            label: 'Buy Credits',
            href: '/billing?package=2',
        });
    });
});
