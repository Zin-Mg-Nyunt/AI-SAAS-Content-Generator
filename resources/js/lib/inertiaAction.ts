import type { Page, VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import type { ActionResult } from '@/composables/actions/types';
import type { FlashToast } from '@/types/ui';

const OFFLINE =
    "We couldn't reach the server. Check your connection and try again.";

export type InertiaActionMessages = {
    /** Shown after success; empty when the next page speaks for itself. */
    success: string;
    /** Shown when the server refused for a reason without a field error. */
    failure: string;
    /** Shown on HTTP 429. */
    tooMany?: string;
};

type VisitMethod = 'post' | 'put' | 'patch' | 'delete';

/**
 * An Inertia POST wrapped as a promise of an ActionResult (D-014), for forms whose
 * server answer is a redirect (Fortify). Validation errors come back per field;
 * 419, 429 and server errors become a message instead of Inertia's error page.
 */
export function postAction(
    url: string,
    data: Record<string, unknown>,
    messages: InertiaActionMessages,
    options: Pick<VisitOptions, 'preserveState' | 'preserveScroll'> = {},
): Promise<ActionResult> {
    return visit('post', url, data, messages, options);
}

/**
 * Like postAction, for a form on one page (`component`) whose server answer redirects
 * back to it with a toast flashed by the server (HLD U6 Settings). The result's message
 * is empty when the server's toast already said it, so the page doesn't repeat it:
 * - back on the same page without an error toast: ok;
 * - back with an error toast (e.g. maintenance, HLD B5.7): not ok;
 * - another page opened instead (e.g. the password confirmation): not ok, nothing to show.
 */
export function pageAction(
    component: string,
    method: VisitMethod,
    url: string,
    data: Record<string, unknown>,
    messages: InertiaActionMessages,
): Promise<ActionResult> {
    return visit(
        method,
        url,
        data,
        messages,
        { preserveState: true, preserveScroll: true },
        (page) => {
            const toast = (page.flash as { toast?: FlashToast } | undefined)
                ?.toast;

            if (page.component !== component || toast?.type === 'error') {
                return { ok: false, message: '' };
            }

            return { ok: true, message: messages.success };
        },
    );
}

function visit(
    method: VisitMethod,
    url: string,
    data: Record<string, unknown>,
    messages: InertiaActionMessages,
    options: Pick<VisitOptions, 'preserveState' | 'preserveScroll'>,
    resultOf: (page: Page) => ActionResult = () => ({
        ok: true,
        message: messages.success,
    }),
): Promise<ActionResult> {
    return new Promise((resolve) => {
        let settled = false;

        const settle = (result: ActionResult): void => {
            if (!settled) {
                settled = true;
                resolve(result);
            }
        };

        const visitOptions: VisitOptions = {
            preserveScroll: true,
            preserveState: 'errors',
            ...options,
            onSuccess: (page) => settle(resultOf(page)),
            onError: (errors) => {
                const fieldErrors = Object.fromEntries(
                    Object.entries(errors).map(([field, message]) => [
                        field,
                        String(message),
                    ]),
                );

                settle({
                    ok: false,
                    message: Object.values(fieldErrors)[0] ?? messages.failure,
                    errors: fieldErrors,
                });
            },
            onHttpException: (response) => {
                settle({
                    ok: false,
                    message:
                        response.status === 429
                            ? (messages.tooMany ??
                              'Too many attempts. Please wait a minute and try again.')
                            : response.status === 419
                              ? 'Your session has ended. Reload the page and try again.'
                              : messages.failure,
                });

                return false;
            },
            onNetworkError: () => {
                settle({ ok: false, message: OFFLINE });

                return false;
            },
            onCancel: () => settle({ ok: false, message: messages.failure }),
            onFinish: () => settle({ ok: false, message: messages.failure }),
        };

        if (method === 'delete') {
            router.delete(url, { ...visitOptions, data: data as never });
        } else {
            router[method](url, data as never, visitOptions);
        }
    });
}
