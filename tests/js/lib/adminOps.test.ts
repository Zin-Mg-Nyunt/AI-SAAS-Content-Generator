import { describe, expect, it } from 'vitest';
import {
    changedFields,
    creditOutcome,
    ledgerActor,
    ledgerReference,
    percent,
    validateModel,
    validateProvider,
} from '@/lib/adminOps';
import type { AdminLedgerEntry, AdminPayment } from '@/types';

const entry: AdminLedgerEntry = {
    id: 1,
    user_id: 101,
    user_label: 'Thiri Aung (#101)',
    type: 'admin_adjustment',
    amount: -20,
    balance_before: 133,
    balance_after: 113,
    reference_type: null,
    reference_id: null,
    admin_name: 'Kyaw Min',
    reason: 'duplicate bonus',
    created_at: '2026-11-18T09:55:00Z',
};

const payment = {
    status: 'pending',
    credits: 150,
    credit_outcome: null,
    stripe_paid_detected_at: null,
} as AdminPayment;

describe('transactions (HLD A7, B3.4)', () => {
    it('describes ledger rows without any user content', () => {
        expect(ledgerReference(entry)).toBe('Correction (−) · duplicate bonus');
        expect(ledgerActor(entry)).toBe('Kyaw Min');
        expect(
            ledgerReference({
                ...entry,
                type: 'generation',
                reference_type: 'generation',
                reference_id: '01JDGEN0000000000000000090',
            }),
        ).toBe('Generation #000090');
    });

    it('flags a payment Stripe reports paid without a webhook', () => {
        expect(creditOutcome(payment).text).toBe('Not yet');
        expect(
            creditOutcome({
                ...payment,
                stripe_paid_detected_at: '2026-10-14T03:00:00Z',
            }).tone,
        ).toBe('danger');
        expect(creditOutcome({ ...payment, status: 'paid' }).text).toBe(
            '+150 granted',
        );
    });
});

describe('activity logs', () => {
    it('lists changed fields and keeps redacted secrets visible', () => {
        expect(
            changedFields({
                before: { a: 1, same: 'x', api_key: '[redacted]' },
                after: { a: 2, same: 'x', api_key: '[redacted]' },
            }).map((row) => row.field),
        ).toEqual(['a', 'api_key']);
    });
});

describe('provider forms', () => {
    const model = {
        model_id: 'gemini-x',
        label: '',
        is_enabled: true,
        user_description: '',
        max_concurrency: '1',
        rpm_limit: '10',
        tpm_limit: '1000',
        rpd_limit: '1000',
        first_token_timeout_s: '20',
        en: true,
        my: false,
    };
    const options = { takenIds: ['gemini-y'], timeoutMin: 5, timeoutMax: 30 };

    it('checks the model limits', () => {
        expect(validateModel(model, options)).toEqual({});
        expect(
            validateModel({ ...model, first_token_timeout_s: '90' }, options)
                .first_token_timeout_s,
        ).toBe('Must be between 5 and 30 seconds.');
        expect(
            validateModel({ ...model, model_id: 'gemini-y' }, options).model_id,
        ).toBeDefined();
        expect(
            validateModel({ ...model, rpm_limit: '' }, options).rpm_limit,
        ).toBeDefined();
        expect(
            validateModel(
                { ...model, rpm_limit: '', is_enabled: false },
                options,
            ),
        ).toEqual({});
    });

    it('needs a key only for a new provider', () => {
        const fields = {
            label: 'Main',
            api_key: '',
            priority: '1',
            is_enabled: true,
        };

        expect(validateProvider(fields, false)).toEqual({});
        expect(validateProvider(fields, true).api_key).toBeDefined();
        expect(percent(0.946)).toBe('94.6%');
    });
});
