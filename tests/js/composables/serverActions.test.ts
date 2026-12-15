import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useBillingActions } from '@/composables/actions/billing';
import { useContactActions } from '@/composables/actions/contact';
import { useContentActions } from '@/composables/actions/content';
import { useGenerationTransport } from '@/composables/actions/generation';
import { downloadTextFile } from '@/lib/download';

vi.mock('@/lib/download', () => ({ downloadTextFile: vi.fn() }));

const fetchMock = vi.fn();

function answer(
    status: number,
    body: unknown = {},
    headers: Record<string, string> = {},
): void {
    fetchMock.mockResolvedValueOnce(
        new Response(status === 204 ? null : JSON.stringify(body), {
            status,
            headers: { 'Content-Type': 'application/json', ...headers },
        }),
    );
}

class FakeEventSource extends EventTarget {
    static last: FakeEventSource;
    closed = false;

    constructor(public url: string) {
        super();
        FakeEventSource.last = this;
    }

    close(): void {
        this.closed = true;
    }

    emit(type: string, data: unknown, lastEventId = ''): void {
        this.dispatchEvent(
            new MessageEvent(type, { data: JSON.stringify(data), lastEventId }),
        );
    }
}

const reload = vi.fn();
const assign = vi.fn();

beforeEach(() => {
    fetchMock.mockReset();
    reload.mockReset();
    assign.mockReset();
    vi.mocked(downloadTextFile).mockReset();
    vi.stubGlobal('fetch', fetchMock);
    vi.stubGlobal('document', { cookie: 'a=1; XSRF-TOKEN=tok%3D' });
    vi.stubGlobal('window', { location: { reload, assign } });
    vi.stubGlobal('EventSource', FakeEventSource);
});

afterEach(() => vi.unstubAllGlobals());

describe('generation transport', () => {
    const transport = useGenerationTransport();
    const request = {
        template_id: 1,
        prompt: 'x',
        tone_type: 'system',
        tone_id: 1,
        language: 'en',
        model_id: 1,
        output_length: 'medium',
        client_request_id: 'r',
    } as const;

    it('starts with the CSRF token and returns the generation', async () => {
        const generation = { id: 'g1', status: 'queued', created_at: 'now' };
        answer(202, { generation });

        expect(await transport.start(request)).toEqual({
            ok: true,
            generation,
        });
        const [url, init] = fetchMock.mock.calls[0];
        expect(url).toBe('/generations');
        expect(init.method).toBe('POST');
        expect(init.headers['X-XSRF-TOKEN']).toBe('tok=');
        expect(JSON.parse(init.body)).toEqual(request);
    });

    it('reports the running generation on 409 generation_active', async () => {
        const generation = { id: 'g0', status: 'streaming', created_at: 'now' };
        answer(409, { code: 'generation_active', message: 'Busy', generation });

        expect(await transport.start(request)).toMatchObject({
            kind: 'generation_active',
            generation,
        });
    });

    it('maps rejections, sign-out and lost connections', async () => {
        answer(422, { message: 'Bad', errors: { prompt: ['Too long.'] } });
        expect(await transport.start(request)).toMatchObject({
            kind: 'rejected',
            errors: { prompt: 'Too long.' },
        });

        answer(402, { message: 'No credits' });
        expect(await transport.start(request)).toMatchObject({
            kind: 'rejected',
            message: 'No credits',
        });

        answer(419, { message: 'CSRF token mismatch.' });
        expect(await transport.start(request)).toMatchObject({
            kind: 'unauthenticated',
        });

        answer(500, { message: 'SQLSTATE secret' });
        const failed = await transport.start(request);
        expect(failed).toMatchObject({ kind: 'network' });
        expect(JSON.stringify(failed)).not.toContain('SQLSTATE');

        fetchMock.mockRejectedValueOnce(new TypeError('offline'));
        expect(await transport.start(request)).toMatchObject({
            kind: 'network',
        });
    });

    it('reads the status; 404 is gone, 429 is a lost connection, 401 reloads', async () => {
        answer(200, { id: 'g1', status: 'queued' });
        expect(await transport.status('g1')).toMatchObject({
            ok: true,
            info: { status: 'queued' },
        });

        answer(404);
        expect(await transport.status('g1')).toMatchObject({
            kind: 'not_found',
        });

        answer(429);
        expect(await transport.status('g1')).toMatchObject({ kind: 'network' });
        expect(reload).not.toHaveBeenCalled();

        answer(401);
        await transport.status('g1');
        expect(reload).toHaveBeenCalledOnce();
    });

    it('maps the cancel answers', async () => {
        answer(409, { code: 'output_started', message: 'm' });
        expect(
            await transport.cancel('g1', { acceptCharge: false }),
        ).toMatchObject({ kind: 'output_started' });

        answer(409, { code: 'already_ended', message: 'm', status: 'failed' });
        expect(
            await transport.cancel('g1', { acceptCharge: true }),
        ).toMatchObject({ kind: 'already_ended', status: 'failed' });

        answer(200, { status: 'cancelled', credit: 'charged' });
        expect(await transport.cancel('g1', { acceptCharge: true })).toEqual({
            ok: true,
            credit: 'charged',
        });
        expect(JSON.parse(fetchMock.mock.calls[2][1].body)).toEqual({
            accept_charge: true,
        });
    });

    function open() {
        const handlers = {
            event: vi.fn(),
            queued: vi.fn(),
            rollover: vi.fn(),
            lost: vi.fn(),
            gone: vi.fn(),
        };

        return { handlers, handle: transport.stream('g1', 7, handlers) };
    }

    it('streams stored events with their seq, after the last one seen', () => {
        const { handlers } = open();
        const source = FakeEventSource.last;

        expect(source.url).toBe('/generations/g1/stream?last_event_id=7');

        source.emit('chunk', { text: 'မင်္ဂလာပါ' }, '8');
        source.emit('error', { code: 'timeout', message: 'm' }, '9');

        expect(handlers.event.mock.calls.map(([event]) => event)).toEqual([
            { type: 'chunk', seq: 8, text: 'မင်္ဂလာပါ' },
            { type: 'error', seq: 9, code: 'timeout', message: 'm' },
        ]);
        expect(handlers.lost).not.toHaveBeenCalled();
    });

    it('a dropped connection is closed and reported once as lost', () => {
        const { handlers } = open();

        FakeEventSource.last.dispatchEvent(new Event('error'));
        FakeEventSource.last.dispatchEvent(new Event('error'));

        expect(FakeEventSource.last.closed).toBe(true);
        expect(handlers.lost).toHaveBeenCalledOnce();
        expect(handlers.event).not.toHaveBeenCalled();
    });

    it('queued and reconnect hints close the stream without a loss', () => {
        const queued = open();
        FakeEventSource.last.emit('queued', {});
        expect(queued.handlers.queued).toHaveBeenCalledOnce();

        const rollover = open();
        FakeEventSource.last.emit('reconnect', {});
        expect(rollover.handlers.rollover).toHaveBeenCalledOnce();
        FakeEventSource.last.dispatchEvent(new Event('error'));
        expect(rollover.handlers.lost).not.toHaveBeenCalled();
    });

    it('delivers nothing after close', () => {
        const { handlers, handle } = open();

        handle.close();
        FakeEventSource.last.emit('chunk', { text: 'late' }, '8');
        FakeEventSource.last.dispatchEvent(new Event('error'));

        expect(handlers.event).not.toHaveBeenCalled();
        expect(handlers.lost).not.toHaveBeenCalled();
    });
});

describe('content actions', () => {
    const actions = useContentActions();

    it('saves with PATCH and shows the server message on refusal', async () => {
        answer(200, {});
        expect(await actions.save('c1', '<p>x</p>')).toMatchObject({
            ok: true,
        });
        expect(fetchMock.mock.calls[0][0]).toBe('/content/c1');
        expect(fetchMock.mock.calls[0][1].method).toBe('PATCH');

        answer(423, { message: 'Maintenance' });
        expect(await actions.save('c1', '<p>x</p>')).toEqual({
            ok: false,
            message: 'Maintenance',
        });
    });

    it('downloads the TXT under the server file name', async () => {
        fetchMock.mockResolvedValueOnce(
            new Response('text', {
                headers: {
                    'Content-Type': 'text/plain; charset=UTF-8',
                    'Content-Disposition':
                        'attachment; filename=cold-brew-2026-12-11.txt',
                },
            }),
        );

        expect(await actions.exportTxt('c1')).toMatchObject({ ok: true });
        expect(downloadTextFile).toHaveBeenCalledWith(
            'cold-brew-2026-12-11.txt',
            'text',
        );

        answer(404);
        expect(await actions.exportTxt('c1')).toMatchObject({ ok: false });
        expect(downloadTextFile).toHaveBeenCalledOnce();
    });

    it('deletes; already deleted elsewhere counts as deleted', async () => {
        answer(204);
        expect(await actions.remove('c1')).toMatchObject({ ok: true });
        answer(404);
        expect(await actions.remove('c1')).toMatchObject({ ok: true });
        answer(500);
        expect(await actions.remove('c1')).toMatchObject({ ok: false });
    });
});

describe('checkout', () => {
    const buy = () => useBillingActions().checkout(2, 'attempt-1');

    it('sends only the package and the purchase id, then opens Stripe', async () => {
        answer(200, { checkout_url: 'https://checkout.stripe.com/c/pay/cs_1' });

        expect(await buy()).toMatchObject({ ok: true });
        const [url, init] = fetchMock.mock.calls[0];
        expect(url).toBe('/billing/checkout');
        expect(JSON.parse(init.body)).toEqual({
            package_id: 2,
            purchase_request_id: 'attempt-1',
        });
        expect(assign).toHaveBeenCalledWith(
            'https://checkout.stripe.com/c/pay/cs_1',
        );
    });

    it.each(['purchase_ended', 'purchase_complete'])(
        'needs a new purchase id after %s',
        async (code) => {
            answer(409, { code, message: 'Over' });

            expect(await buy()).toEqual({
                ok: false,
                message: 'Over',
                attemptEnded: true,
            });
        },
    );

    it('keeps the purchase id when the try may be repeated', async () => {
        answer(502, { code: 'stripe_unavailable', message: 'internal' });
        expect(await buy()).toMatchObject({
            ok: false,
            attemptEnded: false,
            message: expect.stringContaining("haven't been charged"),
        });

        fetchMock.mockRejectedValueOnce(new TypeError('offline'));
        expect(await buy()).toMatchObject({ ok: false, attemptEnded: false });
    });

    it('never follows an address that is not https', async () => {
        answer(200, { checkout_url: 'javascript:alert(1)' });

        expect(await buy()).toMatchObject({ ok: false });
        expect(assign).not.toHaveBeenCalled();
    });
});

describe('contact', () => {
    const submission = {
        name: 'Visitor',
        email: 'visitor@example.com',
        subject: 'A question',
        message: 'How do credits work?',
        website: '',
        started_at: 1_700_000_000_000,
    };

    it('posts the form as JSON and shows the server message', async () => {
        answer(200, { message: 'Message sent.' });

        const result = await useContactActions().send(submission);

        expect(result).toEqual({ ok: true, message: 'Message sent.' });

        const [url, init] = fetchMock.mock.calls[0];

        expect(url).toBe('/contact');
        expect(init.method).toBe('POST');
        expect(JSON.parse(init.body)).toEqual(submission);
    });

    it('returns field errors, a friendly rate-limit message and a lost connection', async () => {
        answer(422, {
            message: 'The email field must be a valid email address.',
            errors: {
                email: ['The email field must be a valid email address.'],
            },
        });
        answer(429, { message: 'Too Many Attempts.' });
        fetchMock.mockRejectedValueOnce(new TypeError('offline'));

        const actions = useContactActions();

        expect(await actions.send(submission)).toEqual({
            ok: false,
            message: 'The email field must be a valid email address.',
            errors: { email: 'The email field must be a valid email address.' },
        });
        expect(await actions.send(submission)).toMatchObject({
            ok: false,
            message: expect.stringContaining('wait a few minutes'),
        });
        expect(await actions.send(submission)).toMatchObject({
            ok: false,
            message: expect.stringContaining("couldn't reach the server"),
        });
    });
});
