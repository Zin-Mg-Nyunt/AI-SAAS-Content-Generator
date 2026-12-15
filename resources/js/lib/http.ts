/** An answer from the server, whatever its status; `data` is null when it wasn't JSON. */
export type HttpAnswer = {
    status: number;
    data: Record<string, unknown> | null;
    response: Response;
};

/** HLD C6.1: no answer within this time counts as a lost connection. */
export const REQUEST_TIMEOUT_MS = 10_000;

/** The CSRF token Laravel keeps in a readable cookie. */
function csrfToken(): string {
    const match = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/.exec(document.cookie);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * A plain JSON request to our own server (not an Inertia visit), or null when
 * there was no answer (offline, timeout).
 */
export async function sendJson(
    method: string,
    url: string,
    body?: Record<string, unknown>,
): Promise<HttpAnswer | null> {
    return send(
        method,
        url,
        body ? JSON.stringify(body) : undefined,
        body ? { 'Content-Type': 'application/json' } : {},
    );
}

/**
 * Like sendJson, but the body is a form with files. The browser sets the multipart
 * Content-Type, so none is given here.
 */
export async function sendForm(
    method: string,
    url: string,
    body: FormData,
): Promise<HttpAnswer | null> {
    return send(method, url, body, {});
}

async function send(
    method: string,
    url: string,
    body: BodyInit | undefined,
    headers: Record<string, string>,
): Promise<HttpAnswer | null> {
    try {
        const response = await fetch(url, {
            method: method.toUpperCase(),
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
                ...headers,
            },
            body,
            signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
        });
        const isJson = (response.headers.get('Content-Type') ?? '').includes(
            'json',
        );

        return {
            status: response.status,
            data:
                isJson && response.status !== 204
                    ? await response.json()
                    : null,
            response,
        };
    } catch {
        return null;
    }
}

export function isOk(answer: HttpAnswer | null): answer is HttpAnswer {
    return answer !== null && answer.status >= 200 && answer.status < 300;
}

/** The server's own message, or a plain fallback. */
export function messageOf(answer: HttpAnswer | null, fallback: string): string {
    if (answer === null) {
        return "We couldn't reach the server. Check your connection and try again.";
    }

    if (answer.status === 401 || answer.status === 419) {
        return 'Your session has ended. Reload the page and log in again.';
    }

    const message = answer.data?.message;

    // A 5xx message may be a technical one; never show it.
    return answer.status < 500 && typeof message === 'string' && message !== ''
        ? message
        : fallback;
}

/** Laravel's 422 `errors`, first message per field. */
export function fieldErrorsOf(
    answer: HttpAnswer,
): Record<string, string> | undefined {
    const errors = answer.data?.errors;

    if (answer.status !== 422 || typeof errors !== 'object' || !errors) {
        return undefined;
    }

    return Object.fromEntries(
        Object.entries(errors).map(([field, messages]) => [
            field,
            String(Array.isArray(messages) ? messages[0] : messages),
        ]),
    );
}
