import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useAuthActions } from '@/composables/actions/auth';
import { useTwoFactorActions } from '@/composables/actions/twoFactor';

type Callbacks = {
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onHttpException?: (response: { status: number }) => boolean | void;
    onNetworkError?: (error: Error) => boolean | void;
    onFinish?: () => void;
};

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/vue3', () => ({ router: { post } }));

/** Makes the next router.post answer through the given callback. */
function nextVisit(answer: (callbacks: Callbacks) => void): void {
    post.mockImplementationOnce(
        (_url: string, _data: unknown, callbacks: Callbacks) => {
            answer(callbacks);
            callbacks.onFinish?.();
        },
    );
}

const assign = vi.fn();

beforeEach(() => {
    post.mockReset();
    assign.mockReset();
    vi.stubGlobal('window', { location: { assign } });
});

afterEach(() => vi.unstubAllGlobals());

describe('auth actions', () => {
    it('logs in through Fortify and needs no toast on success', async () => {
        nextVisit((callbacks) => callbacks.onSuccess?.());

        const result = await useAuthActions().login({
            email: 'a@example.com',
            password: 'secret',
            remember: true,
            intended: '/generate',
        });

        expect(result).toEqual({ ok: true, message: '' });
        expect(post).toHaveBeenCalledWith(
            '/login',
            { email: 'a@example.com', password: 'secret', remember: true },
            expect.objectContaining({ preserveState: 'errors' }),
        );
    });

    it('returns field errors from a refused login', async () => {
        nextVisit((callbacks) =>
            callbacks.onError?.({ email: 'These credentials do not match.' }),
        );

        expect(
            await useAuthActions().login({
                email: 'a@example.com',
                password: 'wrong',
                remember: false,
                intended: null,
            }),
        ).toEqual({
            ok: false,
            message: 'These credentials do not match.',
            errors: { email: 'These credentials do not match.' },
        });
    });

    it('turns a rate limit or a lost connection into a message, not an error page', async () => {
        let suppressed: boolean | void = undefined;

        nextVisit((callbacks) => {
            suppressed = callbacks.onHttpException?.({ status: 429 });
        });
        nextVisit((callbacks) => callbacks.onNetworkError?.(new Error('x')));

        const actions = useAuthActions();
        const submission = {
            name: 'A',
            email: 'a@example.com',
            password: 'long-password',
            password_confirmation: 'long-password',
            terms: true,
            intended: null,
        };

        expect(await actions.register(submission)).toMatchObject({
            ok: false,
            message: expect.stringContaining('Too many sign-ups'),
        });
        expect(suppressed).toBe(false);
        expect(await actions.register(submission)).toMatchObject({
            ok: false,
            message: expect.stringContaining("couldn't reach the server"),
        });
    });

    it('sends the password of the waiting account to link Google, and shows a wrong password on that field', async () => {
        nextVisit((callbacks) =>
            callbacks.onError?.({ email: 'These credentials do not match.' }),
        );

        const result = await useAuthActions().linkGoogle(
            'owner@example.com',
            'wrong',
        );

        expect(post.mock.calls[0][1]).toEqual({
            email: 'owner@example.com',
            password: 'wrong',
            remember: false,
        });
        expect(result).toMatchObject({
            ok: false,
            errors: { password: 'These credentials do not match.' },
        });
    });

    it('keeps the forgot form on screen and never says whether the account exists', async () => {
        nextVisit((callbacks) => callbacks.onSuccess?.());

        expect(
            await useAuthActions().forgotPassword('who@example.com'),
        ).toEqual({
            ok: true,
            message: "If an account exists, we've sent a link.",
        });
        expect(post.mock.calls[0][2]).toMatchObject({ preserveState: true });
    });

    it('opens the Google sign-in in the same window', async () => {
        await useAuthActions().continueWithGoogle(null);

        expect(assign).toHaveBeenCalledWith('/auth/google/redirect');
    });
});

describe('two-factor challenge', () => {
    it('posts the code and reports a wrong one on its field', async () => {
        nextVisit((callbacks) =>
            callbacks.onError?.({ code: 'The provided code was invalid.' }),
        );

        const result = await useTwoFactorActions().challenge({
            code: '123456',
        });

        expect(post.mock.calls[0][0]).toBe('/two-factor-challenge');
        expect(result).toMatchObject({
            ok: false,
            errors: { code: 'The provided code was invalid.' },
        });
    });
});
