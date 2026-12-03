import { describe, expect, it } from 'vitest';
import {
    CHECKOUT_SLOW_AFTER_MS,
    checkoutBanner,
    purchaseBlockReason,
    signedCredits,
    transactionDate,
} from '@/lib/billing';
import type { CheckoutReturn } from '@/types';

const pending: CheckoutReturn = {
    status: 'pending',
    package_name: 'Standard',
    credits: 150,
    amount_cents: 999,
    currency: 'usd',
    created_at: '2026-12-01T08:00:00Z',
};
const start = new Date('2026-12-01T08:00:00Z').getTime();

describe('purchaseBlockReason (HLD B3.2, G-35)', () => {
    const verified = { email_verified_at: '2026-10-12T09:41:00Z' };

    it('blocks everyone during maintenance, admins included', () => {
        expect(purchaseBlockReason({ user: verified, maintenance: true })).toBe(
            'Purchases are paused during maintenance.',
        );
    });

    it('asks unverified users to verify their email', () => {
        expect(
            purchaseBlockReason({
                user: { email_verified_at: null },
                maintenance: false,
            }),
        ).toBe('Verify your email to buy credits.');
    });

    it('allows a verified user', () => {
        expect(
            purchaseBlockReason({ user: verified, maintenance: false }),
        ).toBeNull();
    });
});

describe('checkoutBanner (HLD U5a, design p2–p5)', () => {
    it('confirms a Pending return without adding credits', () => {
        expect(checkoutBanner(pending, start + 1000, null)).toMatchObject({
            kind: 'confirming',
            title: 'Confirming payment…',
            message: expect.stringContaining('Standard · 150 credits · $9.99'),
        });
    });

    it('says it is still waiting once past the limit', () => {
        expect(
            checkoutBanner(pending, start + CHECKOUT_SLOW_AFTER_MS, null),
        ).toMatchObject({ kind: 'slow', title: 'Still waiting for Stripe' });
    });

    it('shows the confirmed purchase with the receipt address', () => {
        expect(
            checkoutBanner(
                { ...pending, status: 'paid' },
                start,
                'thiri.aung@example.com',
            ),
        ).toEqual({
            kind: 'confirmed',
            title: 'Payment confirmed — 150 credits added',
            message: 'A receipt has been sent to thiri.aung@example.com.',
        });
    });

    it('explains a cancelled checkout and a failed payment', () => {
        expect(
            checkoutBanner({ status: 'cancelled' }, start, null),
        ).toMatchObject({ kind: 'cancelled', title: 'Checkout cancelled' });
        expect(
            checkoutBanner({ ...pending, status: 'failed' }, start, null),
        ).toMatchObject({ kind: 'failed' });
        expect(checkoutBanner(null, start, null)).toBeNull();
    });
});

describe('transaction formatting (design p1)', () => {
    it('signs credits with a real minus sign', () => {
        expect(signedCredits(50)).toBe('+50');
        expect(signedCredits(-1)).toBe('−1');
        expect(signedCredits(0)).toBe('0');
    });

    it('shows day, month and time, with the year only for other years', () => {
        const now = new Date(2026, 11, 1);

        expect(
            transactionDate(new Date(2026, 10, 23, 1, 20).toISOString(), now),
        ).toBe('23 Nov, 01:20');
        expect(
            transactionDate(new Date(2025, 9, 12, 8, 2).toISOString(), now),
        ).toBe('12 Oct 2025, 08:02');
        expect(transactionDate('2026-11-23T01:20:00Z', null)).toBe(
            '23 Nov 2026, 01:20',
        );
    });
});
