import { describe, expect, it } from 'vitest';
import {
    registerVerificationActions,
    useVerificationActions,
} from '@/composables/actions/verification';

describe('verification actions (D-014)', () => {
    it('reports "not connected" until an implementation is registered', async () => {
        await expect(useVerificationActions().resend()).resolves.toEqual({
            ok: false,
            message: 'This action is not connected yet.',
        });
    });

    it('delegates to the registered implementation, also for earlier callers', async () => {
        const actions = useVerificationActions();

        registerVerificationActions({
            resend: async () => ({ ok: true, message: 'Sent' }),
        });

        await expect(actions.resend()).resolves.toEqual({
            ok: true,
            message: 'Sent',
        });
    });
});
