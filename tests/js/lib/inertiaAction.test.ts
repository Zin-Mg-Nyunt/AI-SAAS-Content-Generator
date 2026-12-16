import { beforeEach, describe, expect, it, vi } from 'vitest';
import { pageAction } from '@/lib/inertiaAction';

type Callbacks = {
    onSuccess?: (page: { component: string; flash?: unknown }) => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
};

const { patch, del } = vi.hoisted(() => ({ patch: vi.fn(), del: vi.fn() }));

vi.mock('@inertiajs/vue3', () => ({ router: { patch, delete: del } }));

const messages = { success: '', failure: "Couldn't save." };

function nextPatch(answer: (callbacks: Callbacks) => void): void {
    patch.mockImplementationOnce(
        (_url: string, _data: unknown, callbacks: Callbacks) => {
            answer(callbacks);
            callbacks.onFinish?.();
        },
    );
}

beforeEach(() => {
    patch.mockReset();
    del.mockReset();
});

/** Settings tabs (HLD U6): the server's redirect decides the result. */
describe('pageAction', () => {
    it('is ok when the server redirects back to the same page', async () => {
        nextPatch((callbacks) =>
            callbacks.onSuccess?.({ component: 'user/Settings' }),
        );

        expect(
            await pageAction(
                'user/Settings',
                'patch',
                '/settings/profile',
                { name: 'A' },
                messages,
            ),
        ).toEqual({ ok: true, message: '' });
    });

    it('is not ok, silently, when the server flashed an error toast (maintenance)', async () => {
        nextPatch((callbacks) =>
            callbacks.onSuccess?.({
                component: 'user/Settings',
                flash: { toast: { type: 'error', message: 'Back soon.' } },
            }),
        );

        expect(
            await pageAction('user/Settings', 'patch', '/x', {}, messages),
        ).toEqual({ ok: false, message: '' });
    });

    it('is not ok, silently, when another page opened (password confirmation)', async () => {
        nextPatch((callbacks) =>
            callbacks.onSuccess?.({ component: 'auth/ConfirmPassword' }),
        );

        expect(
            await pageAction('user/Settings', 'patch', '/x', {}, messages),
        ).toEqual({ ok: false, message: '' });
    });

    it('returns field errors', async () => {
        nextPatch((callbacks) =>
            callbacks.onError?.({ name: 'Enter your name.' }),
        );

        expect(
            await pageAction('user/Settings', 'patch', '/x', {}, messages),
        ).toEqual({
            ok: false,
            message: 'Enter your name.',
            errors: { name: 'Enter your name.' },
        });
    });

    it('sends a delete with its data in the options', async () => {
        del.mockImplementationOnce(
            (_url: string, options: Callbacks & { data: unknown }) => {
                expect(options.data).toEqual({ confirmation: 'DELETE' });
                options.onSuccess?.({ component: 'user/Settings' });
            },
        );

        expect(
            await pageAction(
                'user/Settings',
                'delete',
                '/settings/profile',
                { confirmation: 'DELETE' },
                messages,
            ),
        ).toEqual({ ok: true, message: '' });
    });
});
