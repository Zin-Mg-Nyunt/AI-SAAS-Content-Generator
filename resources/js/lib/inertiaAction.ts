import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import type { ActionResult } from '@/composables/actions/types';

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
    return new Promise((resolve) => {
        let settled = false;

        const settle = (result: ActionResult): void => {
            if (!settled) {
                settled = true;
                resolve(result);
            }
        };

        router.post(url, data as never, {
            preserveScroll: true,
            preserveState: 'errors',
            ...options,
            onSuccess: () => settle({ ok: true, message: messages.success }),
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
        });
    });
}
