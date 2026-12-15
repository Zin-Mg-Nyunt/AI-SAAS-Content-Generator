import type {
    GenerationCancelResult,
    GenerationStreamHandle,
    GenerationTransport,
    TransportError,
} from '@/composables/actions/generation';
import type {
    ActiveGeneration,
    GenerationCancelCredit,
    GenerationStatus,
    GenerationStatusInfo,
    GenerationStreamEvent,
} from '@/types';

/**
 * Preview-only mock **server** for generations (D-014, D-028 final). Nothing
 * is stored, no credit moves and no model is called; state lives in this tab.
 * A simulated worker moves each job queued → processing → streaming (first
 * chunk accepted) → final, independent of any open stream, so the page sees
 * the same behaviour as against the real server. The server rules are
 * mirrored: one active generation per user (409 `generation_active`), cancel
 * before the first accepted chunk → released, after it → 409
 * `output_started` unless `acceptCharge`, ended → 409 `already_ended`.
 *
 * Words in the prompt pick a scenario:
 * - `cutoff` → Incomplete; `fail` → Failed after some text;
 * - `slow` → a long queue wait (≈12 s) to try Cancel while queued;
 * - `think` → a long wait for the first chunk (≈10 s) to try Cancel while
 *   processing (released, no dialog);
 * - `race` → the first chunk is accepted at the moment a cancel arrives while
 *   processing (first-chunk acceptance wins: 409 → dialog);
 * - `ended` → the generation completes while the cancel is on its way
 *   (409 `already_ended`: the page shows Completed);
 * - `offline` → the network drops for 75 s after a few chunks (Reconnecting…,
 *   then Connection Lost; Generate and Cancel stay disabled; it completes
 *   meanwhile and the next check shows the outcome);
 * - `busy` → another tab already has an active generation (409
 *   `generation_active`: it is adopted, no second POST);
 * - otherwise → Completed after one short drop (≈3 s) with a duplicate chunk.
 * Resume ids handed out by MockGenerate / MockDashboard: …096 (connection
 * lost on load), …097 (processing), …098 (queued), …099 (streaming).
 */

type Outcome = 'done' | 'incomplete' | 'error';

type MockJob = {
    id: string;
    status: GenerationStatus;
    createdAt: string;
    endedAt: string | null;
    pieces: string[];
    outcome: Outcome;
    contentHtml: string;
    events: GenerationStreamEvent[];
    nextPiece: number;
    queueMs: number;
    thinkMs: number;
    race: boolean;
    endOnCancel: boolean;
    /** Network outage (ms) once a few chunks were sent; 0 = none. */
    outageMs: number;
    /** Short stream drop once mid-way (default scenario). */
    dropOnce: boolean;
    timer: ReturnType<typeof setTimeout> | null;
    contentId: string | null;
    credit: GenerationCancelCredit | null;
};

const CHUNK_INTERVAL_MS = 120;
const STREAM_POLL_MS = 100;
const PREVIEW_FAILURE =
    'This AI model is very busy: too many people are using it right now. No credit was used. Choose another model, or try again in a few minutes.';
const LOST_ON_LOAD_ID = '01JDGEN0000000000000000096';
const PROCESSING_ID = '01JDGEN0000000000000000097';
const QUEUED_ID = '01JDGEN0000000000000000098';
const STREAMING_ID = '01JDGEN0000000000000000099';

const jobs = new Map<string, MockJob>();
const acknowledged = new Set<string>();
let counter = 0;
/** Simulated browser ↔ server outage: every request fails until then. */
let networkDownUntil = 0;

const delay = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));
const networkDown = () => Date.now() < networkDownUntil;
const networkError: TransportError = {
    ok: false,
    kind: 'network',
    message: "We couldn't reach the server (preview outage).",
};

function sampleMarkdown(topic: string): string {
    return [
        `# ${topic}`,
        '',
        'Preview sample: three ideas worth trying this week. This text is streamed by the local mock, not by a model.',
        '',
        '## Why it works',
        '',
        'Short, clear messages travel further. Lead with the benefit, keep one call to action and say exactly when and where.',
        '',
        '- Open with a question your audience already asks.',
        '- Show one concrete detail: a price, a time or a place.',
        '- End with a single, friendly next step.',
        '',
        'Ready to share? Copy it, adjust the details and post it today.',
    ].join('\n');
}

function escapeHtml(text: string): string {
    return text
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

/** Tiny Markdown → HTML for the sample only (headings, lists, paragraphs). */
function sampleHtml(markdown: string): string {
    const html: string[] = [];
    let list: string[] = [];

    const flushList = () => {
        if (list.length > 0) {
            html.push(`<ul>${list.join('')}</ul>`);
            list = [];
        }
    };

    for (const line of markdown.split('\n')) {
        if (line.startsWith('- ')) {
            list.push(`<li>${escapeHtml(line.slice(2))}</li>`);
            continue;
        }

        flushList();

        if (line.startsWith('## ')) {
            html.push(`<h2>${escapeHtml(line.slice(3))}</h2>`);
        } else if (line.startsWith('# ')) {
            html.push(`<h1>${escapeHtml(line.slice(2))}</h1>`);
        } else if (line.trim() !== '') {
            html.push(`<p>${escapeHtml(line)}</p>`);
        }
    }

    flushList();

    return html.join('');
}

/** Splits into pieces of ~3 words, keeping all whitespace and newlines. */
function chunkText(text: string): string[] {
    const words = text.match(/\S+\s*|\s+/g) ?? [];
    const chunks: string[] = [];

    for (let i = 0; i < words.length; i += 3) {
        chunks.push(words.slice(i, i + 3).join(''));
    }

    return chunks;
}

function topicFrom(prompt: string): string {
    const trimmed = prompt.trim().replace(/\s+/g, ' ');

    return trimmed.length > 60 ? `${trimmed.slice(0, 60)}…` : trimmed;
}

function isActive(status: GenerationStatus): boolean {
    return (
        status === 'queued' || status === 'processing' || status === 'streaming'
    );
}

function createJob(
    id: string,
    topic: string,
    options: Partial<MockJob> = {},
): MockJob {
    const markdown = sampleMarkdown(topic);
    let pieces = chunkText(markdown);
    const outcome = options.outcome ?? 'done';

    if (outcome === 'incomplete') {
        pieces = pieces.slice(0, Math.ceil(pieces.length * 0.7));
    } else if (outcome === 'error') {
        pieces = pieces.slice(0, Math.ceil(pieces.length * 0.4));
    }

    const job: MockJob = {
        id,
        status: 'queued',
        createdAt: new Date().toISOString(),
        endedAt: null,
        pieces,
        outcome,
        contentHtml: sampleHtml(markdown),
        events: [],
        nextPiece: 0,
        queueMs: 4000,
        thinkMs: 1500,
        race: false,
        endOnCancel: false,
        outageMs: 0,
        dropOnce: false,
        timer: null,
        contentId: null,
        credit: null,
        ...options,
    };

    jobs.set(id, job);

    return job;
}

function pushEvent(job: MockJob, event: GenerationStreamEvent): void {
    job.events.push(event);
}

function nextSeq(job: MockJob): number {
    return job.events.length + 1;
}

/** The simulated worker's final transition (only while streaming). */
function finalise(job: MockJob): void {
    const seq = nextSeq(job);

    job.endedAt = new Date().toISOString();

    if (job.outcome === 'incomplete') {
        job.status = 'incomplete';
        pushEvent(job, { type: 'incomplete', seq, reason: 'max_tokens' });
    } else if (job.outcome === 'error') {
        job.status = 'failed';
        pushEvent(job, {
            type: 'error',
            seq,
            code: 'provider_busy',
            message: PREVIEW_FAILURE,
        });
    } else {
        job.status = 'completed';
        job.contentId = `01JDCONPREVIEW${String(++counter).padStart(12, '0')}`;
        pushEvent(job, {
            type: 'done',
            seq,
            content_id: job.contentId,
            content_html: job.contentHtml,
        });
    }
}

/** First-chunk accept: processing → streaming with chunk seq 1 (one step, like the row lock). */
function acceptFirstChunk(job: MockJob): void {
    if (job.status !== 'processing') {
        return;
    }

    job.status = 'streaming';
    pushEvent(job, { type: 'chunk', seq: 1, text: job.pieces[0] ?? '' });
    job.nextPiece = 1;
}

function runWorker(job: MockJob): void {
    const step = () => {
        job.timer = null;

        if (!isActive(job.status)) {
            return; // Cancelled: discard, never write again.
        }

        if (job.status === 'queued') {
            job.status = 'processing';
            job.timer = setTimeout(step, job.thinkMs);

            return;
        }

        if (job.status === 'processing') {
            acceptFirstChunk(job);
        } else if (job.nextPiece < job.pieces.length) {
            pushEvent(job, {
                type: 'chunk',
                seq: nextSeq(job),
                text: job.pieces[job.nextPiece],
            });
            job.nextPiece++;

            if (job.outageMs > 0 && job.nextPiece === 6) {
                networkDownUntil = Date.now() + job.outageMs;
            }
        } else {
            finalise(job);

            return;
        }

        job.timer = setTimeout(step, CHUNK_INTERVAL_MS);
    };

    job.timer = setTimeout(step, job.queueMs);
}

/** The ids the mock page props hand out for resume previews. */
function findJob(id: string): MockJob | undefined {
    if (jobs.has(id)) {
        return jobs.get(id);
    }

    const topic = 'Weekend brunch special at Shwe Café';

    if (id === QUEUED_ID) {
        runWorker(createJob(id, topic));
    } else if (id === PROCESSING_ID) {
        // Claimed, waiting ≈10 s for the first chunk: Cancel → released.
        runWorker(
            createJob(id, topic, { status: 'processing', queueMs: 10000 }),
        );
    } else if (id === STREAMING_ID || id === LOST_ON_LOAD_ID) {
        const job = createJob(id, topic, { status: 'processing', thinkMs: 0 });

        acceptFirstChunk(job);

        for (let i = 1; i < 12 && i < job.pieces.length; i++) {
            pushEvent(job, {
                type: 'chunk',
                seq: nextSeq(job),
                text: job.pieces[i],
            });
        }

        job.nextPiece = Math.min(12, job.pieces.length);
        job.queueMs = CHUNK_INTERVAL_MS;
        runWorker(job);

        if (id === LOST_ON_LOAD_ID) {
            networkDownUntil = Date.now() + 75000;
        }
    }

    return jobs.get(id);
}

function statusInfo(job: MockJob): GenerationStatusInfo {
    return {
        id: job.id,
        status: job.status,
        ended_at: job.endedAt,
        replay_available: true,
        content_id: job.contentId,
        failure_code: job.status === 'failed' ? 'provider_busy' : null,
        failure_message: job.status === 'failed' ? PREVIEW_FAILURE : null,
    };
}

function activeJob(): MockJob | undefined {
    return [...jobs.values()].find((job) => isActive(job.status));
}

function asActive(job: MockJob): ActiveGeneration {
    return {
        id: job.id,
        status: job.status as ActiveGeneration['status'],
        created_at: job.createdAt,
    };
}

/** The cancel transaction under the generation row lock (B2.1 step 10). */
function cancelJob(
    job: MockJob,
    acceptCharge: boolean,
): GenerationCancelResult {
    if (job.status === 'cancelled') {
        return { ok: true, credit: job.credit ?? 'released' };
    }

    if (!isActive(job.status)) {
        return {
            ok: false,
            kind: 'already_ended',
            message: 'This generation has already ended.',
            status: job.status as Exclude<
                GenerationStatus,
                'queued' | 'processing' | 'streaming'
            >,
        };
    }

    // `race`: the worker's accept was granted the row lock first.
    if (job.race && job.status === 'processing') {
        acceptFirstChunk(job);
    }

    if (job.status === 'streaming' && !acceptCharge) {
        return {
            ok: false,
            kind: 'output_started',
            message: 'Output has started.',
        };
    }

    job.credit = job.status === 'streaming' ? 'charged' : 'released';
    job.status = 'cancelled';
    job.endedAt = new Date().toISOString();
    acknowledged.add(job.id);
    pushEvent(job, {
        type: 'cancelled',
        seq: nextSeq(job),
        credit: job.credit,
    });

    if (job.timer !== null) {
        clearTimeout(job.timer);
        job.timer = null;
    }

    return { ok: true, credit: job.credit };
}

export const mockGenerationTransport: GenerationTransport = {
    async start(request) {
        await delay(500);

        if (networkDown()) {
            return networkError;
        }

        const prompt = request.prompt.toLowerCase();
        const existing = activeJob();

        if (existing) {
            return {
                ok: false,
                kind: 'generation_active',
                message: 'A generation is already running.',
                generation: asActive(existing),
            };
        }

        const id = `01JDGENPREVIEW${String(++counter).padStart(12, '0')}`;
        const topic = topicFrom(request.prompt);

        if (prompt.includes('busy')) {
            // Another tab started this one a moment ago.
            const other = createJob(id, topic, { queueMs: 1000 });

            runWorker(other);

            return {
                ok: false,
                kind: 'generation_active',
                message: 'A generation is already running.',
                generation: asActive(other),
            };
        }

        const job = createJob(id, topic, {
            outcome: prompt.includes('cutoff')
                ? 'incomplete'
                : prompt.includes('fail')
                  ? 'error'
                  : 'done',
            queueMs: prompt.includes('slow') ? 12000 : 3000,
            thinkMs:
                prompt.includes('think') || prompt.includes('race')
                    ? 10000
                    : 1500,
            race: prompt.includes('race'),
            endOnCancel: prompt.includes('ended'),
            outageMs: prompt.includes('offline') ? 75000 : 0,
            dropOnce: !['offline', 'cutoff', 'fail', 'busy'].some((word) =>
                prompt.includes(word),
            ),
        });

        runWorker(job);

        return { ok: true, generation: asActive(job) };
    },

    async status(id) {
        await delay(150);

        if (networkDown()) {
            return networkError;
        }

        const job = findJob(id);

        return job
            ? { ok: true, info: statusInfo(job) }
            : {
                  ok: false,
                  kind: 'not_found',
                  message: 'Generation not found.',
              };
    },

    async cancel(id, { acceptCharge }) {
        await delay(300);

        if (networkDown()) {
            return networkError;
        }

        const job = findJob(id);

        if (!job) {
            return {
                ok: false,
                kind: 'not_found',
                message: 'Generation not found.',
            };
        }

        if (job.endOnCancel && isActive(job.status)) {
            // The worker finished while the cancel was on its way.
            if (job.timer !== null) {
                clearTimeout(job.timer);
            }

            job.status = 'streaming';

            while (job.nextPiece < job.pieces.length) {
                pushEvent(job, {
                    type: 'chunk',
                    seq: nextSeq(job),
                    text: job.pieces[job.nextPiece++],
                });
            }

            finalise(job);
        }

        return cancelJob(job, acceptCharge);
    },

    async acknowledge(id) {
        await delay(100);

        if (networkDown()) {
            return networkError;
        }

        const first = !acknowledged.has(id);

        acknowledged.add(id);

        return { ok: true, first };
    },

    stream(id, lastEventId, handlers): GenerationStreamHandle {
        let timer: ReturnType<typeof setTimeout> | null = null;
        let closed = false;
        // A reconnect re-sends the last applied event once (a duplicate the
        // page must ignore); after that only newer events.
        let cursor = lastEventId > 0 ? lastEventId - 1 : 0;

        const later = (ms: number, run: () => void) => {
            timer = setTimeout(() => {
                if (!closed) {
                    run();
                }
            }, ms);
        };

        const job = networkDown() ? undefined : findJob(id);

        if (networkDown()) {
            later(300, () => handlers.lost());
        } else if (!job) {
            later(100, () => handlers.gone());
        } else if (job.status === 'queued') {
            later(100, () => handlers.queued());
        } else {
            // HLD C6.2: after a refresh (last id 0) a Failed, Incomplete or
            // Cancelled generation sends only its final event, no text.
            const finalOnly =
                lastEventId === 0 &&
                ['failed', 'incomplete', 'cancelled'].includes(job.status);

            const pump = () => {
                if (networkDown()) {
                    handlers.lost();

                    return;
                }

                const pending = finalOnly
                    ? job.events.slice(-1)
                    : job.events.filter((event) => event.seq > cursor);

                for (const event of pending) {
                    if (
                        job.dropOnce &&
                        event.type === 'chunk' &&
                        event.seq > Math.ceil(job.pieces.length / 2)
                    ) {
                        job.dropOnce = false;
                        handlers.lost();

                        return;
                    }

                    handlers.event(event);
                    cursor = Math.max(cursor, event.seq);

                    if (event.type !== 'chunk') {
                        return;
                    }
                }

                later(STREAM_POLL_MS, pump);
            };

            // Stored events go out at once (no pacing), then the live loop.
            later(50, pump);
        }

        return {
            close() {
                closed = true;

                if (timer !== null) {
                    clearTimeout(timer);
                }
            },
        };
    },
};

/**
 * Preview-only: the Markdown of a mock generation by its content id, so the
 * mock Export TXT can download real preview text (null when unknown).
 */
export function mockContentText(contentId: string): string | null {
    for (const job of jobs.values()) {
        if (job.contentId === contentId) {
            return job.pieces.join('');
        }
    }

    return null;
}
