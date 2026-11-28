/**
 * Typing effect of the Output Box (HLD C6.2, D-027 Q6): one ordered reveal
 * buffer per record. The received text grows only by appending (seq order,
 * duplicates already dropped by the engine); the reveal cursor only moves
 * forward. Each arrival gets a deadline (catch-up limit: 3 s for a restored
 * backlog, 0.5 s for live text) and each frame moves the cursor at least at
 * the base speed and fast enough to meet every pending deadline. Pure
 * functions, driven by the caller's clock (requestAnimationFrame in the app,
 * fake time in tests). Status, credits and buttons never wait for this.
 */

/** Base speed [Starting value]: about 250 characters per second. */
export const TYPING_BASE_CPS = 250;
/** Catch-up limit for a backlog restored after a refresh or navigation back. */
export const TYPING_RESTORE_CATCH_UP_MS = 3000;
/** Catch-up limit for live text: never more than ~0.5 s behind what was received. */
export const TYPING_LIVE_CATCH_UP_MS = 500;

export type RevealMark = {
    /** Received length (UTF-16 index) this arrival ends at. */
    end: number;
    /** Time by which the cursor must reach `end`. */
    deadline: number;
};

export type RevealState = {
    /** Revealed length (UTF-16 index, always on a code point boundary). */
    cursor: number;
    received: number;
    marks: RevealMark[];
};

export function initialReveal(): RevealState {
    return { cursor: 0, received: 0, marks: [] };
}

/** New text arrived (the received length grew to `received`). */
export function revealArrival(
    state: RevealState,
    received: number,
    now: number,
    catchUpMs: number,
): RevealState {
    if (received <= state.received) {
        return state;
    }

    return {
        ...state,
        received,
        marks: [...state.marks, { end: received, deadline: now + catchUpMs }],
    };
}

/** Never split a surrogate pair (emoji, rare scripts); Burmese is BMP code points. */
export function codePointBoundary(text: string, index: number): number {
    if (index <= 0 || index >= text.length) {
        return Math.max(0, Math.min(index, text.length));
    }

    const previous = text.charCodeAt(index - 1);

    return previous >= 0xd800 && previous <= 0xdbff ? index + 1 : index;
}

/** One animation frame: `dtMs` since the previous frame, `now` the current time. */
export function revealFrame(
    state: RevealState,
    text: string,
    now: number,
    dtMs: number,
    baseCps: number = TYPING_BASE_CPS,
): RevealState {
    if (state.cursor >= state.received) {
        return state.marks.length > 0 ? { ...state, marks: [] } : state;
    }

    let target = state.cursor + (baseCps * Math.max(dtMs, 0)) / 1000;

    for (const mark of state.marks) {
        if (mark.end <= state.cursor) {
            continue;
        }

        const left = mark.deadline - now;

        if (left <= 0) {
            target = Math.max(target, mark.end);
        } else {
            const rate = (mark.end - state.cursor) / left;

            target = Math.max(target, state.cursor + rate * Math.max(dtMs, 0));
        }
    }

    const cursor = codePointBoundary(
        text,
        Math.min(
            state.received,
            Math.max(state.cursor + 1, Math.floor(target)),
        ),
    );

    return {
        cursor,
        received: state.received,
        marks: state.marks.filter((mark) => mark.end > cursor),
    };
}

/** Reduced motion or a final reset: everything received is shown at once. */
export function revealAll(state: RevealState): RevealState {
    return { cursor: state.received, received: state.received, marks: [] };
}
