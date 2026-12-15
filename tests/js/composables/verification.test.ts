import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    registerVerificationActions,
    useVerificationActions,
} from '@/composables/actions/verification';

const fetchMock = vi.fn();

function answer(status: number): void {
    fetchMock.mockResolvedValueOnce(
        new Response(status === 204 ? null : '{}', {
            status,
            headers: { 'Content-Type': 'application/json' },
        }),
    );
}

beforeEach(() => {
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
    vi.stubGlobal('document', { cookie: '' });
});

afterEach(() => vi.unstubAllGlobals());

describe('verification actions (D-014)', () => {
    it('asks the server to resend and maps its answers', async () => {
        const actions = useVerificationActions();

        answer(202);
        answer(204);
        answer(401);
        answer(429);

        expect(await actions.resend()).toEqual({
            ok: true,
            message: "We've sent a new verification link to your email.",
        });
        expect(await actions.resend()).toEqual({
            ok: true,
            message: 'Your email is already verified.',
        });
        expect(await actions.resend()).toMatchObject({
            ok: false,
            message: 'Log in first, then ask for a new link.',
        });
        expect(await actions.resend()).toMatchObject({
            ok: false,
            message: expect.stringContaining('wait a minute'),
        });
        expect(fetchMock.mock.calls[0][0]).toBe(
            '/email/verification-notification',
        );
        expect(fetchMock.mock.calls[0][1].method).toBe('POST');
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
