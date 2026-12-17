import { describe, expect, it } from 'vitest';
import type { RevealState } from '@/lib/typingReveal';
import {
    TYPING_LIVE_CATCH_UP_MS,
    TYPING_RESTORE_CATCH_UP_MS,
    codePointBoundary,
    initialReveal,
    revealAll,
    revealArrival,
    revealFrame,
} from '@/lib/typingReveal';

const FRAME = 16;

/** Runs frames until the cursor reaches the end; returns the time taken. */
function runUntilDone(
    state: RevealState,
    text: string,
    start: number,
): { state: RevealState; elapsed: number; frames: number } {
    let now = start;
    let frames = 0;

    while (state.cursor < state.received && frames < 10_000) {
        now += FRAME;
        frames++;
        state = revealFrame(state, text, now, FRAME);
    }

    return { state, elapsed: now - start, frames };
}

describe('typing effect (HLD C6.2, D-027 Q6)', () => {
    it('types a short text at about the base speed, never as one block', () => {
        const text = 'x'.repeat(250);
        let state = revealArrival(
            initialReveal(),
            text.length,
            0,
            TYPING_LIVE_CATCH_UP_MS,
        );

        state = revealFrame(state, text, FRAME, FRAME);
        expect(state.cursor).toBeGreaterThan(0);
        expect(state.cursor).toBeLessThan(text.length);

        // A live arrival is cleared within the 0.5 s catch-up limit.
        const done = runUntilDone(state, text, FRAME);

        expect(done.elapsed).toBeLessThanOrEqual(
            TYPING_LIVE_CATCH_UP_MS + FRAME,
        );
    });

    it('finishes a long restored backlog within the 3 s catch-up limit', () => {
        const text = 'y'.repeat(20_000);
        const state = revealArrival(
            initialReveal(),
            text.length,
            0,
            TYPING_RESTORE_CATCH_UP_MS,
        );
        const done = runUntilDone(state, text, 0);

        expect(done.elapsed).toBeLessThanOrEqual(
            TYPING_RESTORE_CATCH_UP_MS + FRAME,
        );
        expect(done.frames).toBeGreaterThan(10);
        expect(done.state.cursor).toBe(text.length);
    });

    it('queues live text behind the restored backlog, in order', () => {
        const restored = 'a'.repeat(1000);
        const full = `${restored}${'b'.repeat(100)}`;
        let state = revealArrival(
            initialReveal(),
            restored.length,
            0,
            TYPING_RESTORE_CATCH_UP_MS,
        );

        state = revealFrame(state, full, FRAME, FRAME);
        state = revealArrival(
            state,
            full.length,
            FRAME,
            TYPING_LIVE_CATCH_UP_MS,
        );

        let now = FRAME;
        let shown = '';

        while (state.cursor < state.received) {
            now += FRAME;
            state = revealFrame(state, full, now, FRAME);
            const next = full.slice(0, state.cursor);

            expect(next.startsWith(shown)).toBe(true);
            shown = next;
        }

        expect(shown).toBe(full);
    });

    it('never splits a surrogate pair', () => {
        const text = 'ab😀cd';

        expect(codePointBoundary(text, 3)).toBe(4);
        expect(codePointBoundary(text, 2)).toBe(2);
        expect(codePointBoundary(text, 99)).toBe(text.length);
    });

    it('catches up on the first frame after a hidden tab comes back', () => {
        const text = 'z'.repeat(2_000);
        let state = revealArrival(
            initialReveal(),
            500,
            0,
            TYPING_LIVE_CATCH_UP_MS,
        );

        state = revealFrame(state, text, FRAME, FRAME);
        // Hidden: the browser runs no frames while more text arrives.
        state = revealArrival(state, 1_200, 100, TYPING_LIVE_CATCH_UP_MS);
        state = revealArrival(state, 2_000, 5_000, TYPING_LIVE_CATCH_UP_MS);

        // Back after 20 s: one frame shows everything received, in order.
        state = revealFrame(state, text, 20_000, 20_000 - FRAME);

        expect(state).toEqual({ cursor: 2_000, received: 2_000, marks: [] });
    });

    it('shows everything at once for reduced motion', () => {
        const state = revealArrival(
            initialReveal(),
            500,
            0,
            TYPING_LIVE_CATCH_UP_MS,
        );

        expect(revealAll(state).cursor).toBe(500);
    });
});
