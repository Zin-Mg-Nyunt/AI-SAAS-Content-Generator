import { describe, expect, it } from 'vitest';
import {
    adjustmentPreview,
    applyUserChange,
    canSuspendOrDelete,
    isAdminRole,
    changeReason,
    describeChange,
    signInLabel,
    suspendButtonLabel,
    suspensionEnd,
    userStatusLabel,
} from '@/lib/adminUsers';
import type { AdminUserRow } from '@/types';

const user: AdminUserRow = {
    id: 101,
    name: 'Thiri Aung',
    email: 'thiri@example.com',
    role: 'user',
    status: 'active',
    suspended_until: null,
    sign_in_methods: ['password', 'google'],
    two_factor_enabled: false,
    available_credits: 37,
    generations_count: 48,
    created_at: '2026-10-12T09:30:00Z',
};

describe('suspension (B5.4)', () => {
    const now = new Date('2026-11-23T01:33:00Z');

    it('ends after the chosen days, or never', () => {
        expect(suspensionEnd('7', '', now)?.toISOString()).toBe(
            '2026-11-30T01:33:00.000Z',
        );
        expect(suspensionEnd('permanent', '', now)).toBeNull();
        expect(suspensionEnd('custom', '', now)).toBeNull();
        expect(suspensionEnd('custom', '2026-12-01T10:00', now)).not.toBeNull();
    });

    it('names the button and the badge', () => {
        expect(suspendButtonLabel('1')).toBe('Suspend for 1 day');
        expect(suspendButtonLabel('30')).toBe('Suspend for 30 days');
        expect(suspendButtonLabel('permanent')).toBe('Suspend permanently');
        expect(userStatusLabel(user, false)).toBeUndefined();
        expect(
            userStatusLabel(
                { status: 'suspended', suspended_until: null },
                false,
            ),
        ).toBe('Suspended · permanent');
        expect(
            userStatusLabel(
                {
                    status: 'suspended',
                    suspended_until: '2026-11-30T01:33:00Z',
                },
                false,
            ),
        ).toBe('Suspended · until 30 Nov');
    });

    it('offers no suspend or delete for admins (G-23)', () => {
        expect(canSuspendOrDelete({ role: 'admin' })).toBe(false);
        expect(canSuspendOrDelete({ role: 'superadmin' })).toBe(false);
        expect(canSuspendOrDelete({ role: 'user' })).toBe(true);
    });
});

describe('admin role', () => {
    it('treats the superadmin as an admin (D-039) and a user as not', () => {
        expect(isAdminRole('superadmin')).toBe(true);
        expect(isAdminRole('admin')).toBe(true);
        expect(isAdminRole('user')).toBe(false);
    });
});

describe('credit adjustment (B5.3)', () => {
    it('previews the new balance', () => {
        expect(adjustmentPreview('add', '5', 32)).toEqual({
            amount: 5,
            after: 37,
            error: null,
        });
        expect(adjustmentPreview('deduct', '37', 37).after).toBe(0);
    });

    it('refuses overdrawing, zero and non-numbers', () => {
        expect(adjustmentPreview('deduct', '50', 37).error).toBe(
            "Can't deduct more than the 37 available credits.",
        );

        for (const input of ['0', '-3', '1.5', 'ten']) {
            expect(adjustmentPreview('add', input, 37).amount).toBeNull();
        }

        expect(adjustmentPreview('add', '', 37).error).toBeNull();
    });
});

describe('labels and local changes', () => {
    it('describes sign-in methods and admin log changes', () => {
        expect(signInLabel(['password'], true)).toBe('Password · 2FA');
        expect(
            describeChange(
                {
                    before: { balance: 133 },
                    after: { balance: 113, amount: -20 },
                },
                false,
            ),
        ).toBe('133 → 113 (−20)');
        expect(
            describeChange(
                {
                    before: { status: 'active' },
                    after: { status: 'suspended', until: '2026-11-29' },
                },
                false,
            ),
        ).toBe('active → suspended until 29 Nov 2026');
        expect(changeReason({ after: null })).toBe('—');
    });

    it('applies an accepted change to the row', () => {
        expect(
            applyUserChange(user, { action: 'suspend', until: null })?.status,
        ).toBe('suspended');
        expect(
            applyUserChange(user, { action: 'credits', amount: -7 })
                ?.available_credits,
        ).toBe(30);
        expect(applyUserChange(user, { action: 'delete' })).toBeNull();
    });
});
