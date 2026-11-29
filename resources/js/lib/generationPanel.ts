import type { ConnectionState, GenerationState } from '@/lib/generationState';

/**
 * Which view the Output Box shows (HLD A6 U2, design p6–p11):
 * - `empty`: nothing to show (design p6).
 * - `saved`: a Completed owner after a refresh, shown at once from Content
 *   History (no typing effect).
 * - `logo`: active before the first text: animated logo with "Waiting…" /
 *   "Generating…" (or the connection message) and Cancel (design p7–p8).
 * - `output`: text (streaming or kept after the end) and the final view.
 */
export type PanelView = 'empty' | 'saved' | 'logo' | 'output';

export function panelView(
    state: Pick<GenerationState, 'phase' | 'text'>,
    hasSavedContent: boolean,
): PanelView {
    if (state.phase === 'idle') {
        return hasSavedContent ? 'saved' : 'empty';
    }

    if (
        (state.phase === 'starting' || state.phase === 'active') &&
        state.text === ''
    ) {
        return 'logo';
    }

    return 'output';
}

/** The browser connection shown by the panel: only meaningful while active. */
export function panelConnection(
    state: Pick<GenerationState, 'phase' | 'connection'>,
): ConnectionState {
    return state.phase === 'active' ? state.connection : 'connected';
}

/**
 * Cancel is shown while the server status is active (queued, processing,
 * streaming), not while the POST is still on its way; whether it is enabled
 * is the engine's `canCancel` (D-028: disabled while the connection is lost
 * or a cancel is in flight).
 */
export function panelShowsCancel(
    state: Pick<GenerationState, 'phase'>,
): boolean {
    return state.phase === 'active';
}

/**
 * The typing caret (design p9) shows only while text is being revealed or
 * still arriving: hidden once everything is typed out after the end, while
 * the connection is reconnecting or lost (nothing streams), and behind an
 * outcome bar.
 */
export function panelShowsCaret(
    state: Pick<GenerationState, 'phase' | 'connection'>,
    view: { hasText: boolean; caughtUp: boolean; notice: boolean },
): boolean {
    if (!view.hasText || view.notice) {
        return false;
    }

    if (!view.caughtUp) {
        return true;
    }

    return state.phase === 'active' && state.connection === 'connected';
}

/**
 * The outcome bar for a non-Completed final status (HLD A6 U2, design p11).
 * `icon` is a key the panel maps to an icon; `copy` offers Copy when text was
 * received (it stays visible, read-only, never saved: D-025, D-028).
 */
export type OutcomeNotice = {
    tone: 'warning' | 'danger' | 'neutral';
    icon: 'cut' | 'failed' | 'expired' | 'cancelled';
    title?: string;
    alert: boolean;
    copy: boolean;
};

export function outcomeNotice(
    state: Pick<GenerationState, 'phase' | 'serverStatus' | 'text'>,
): OutcomeNotice | null {
    if (state.phase !== 'ended') {
        return null;
    }

    const hasText = state.text !== '';

    switch (state.serverStatus) {
        case 'incomplete':
            return {
                tone: 'warning',
                icon: 'cut',
                title: 'Response cut off',
                alert: false,
                copy: hasText,
            };
        case 'failed':
            return {
                tone: 'danger',
                icon: 'failed',
                alert: true,
                copy: hasText,
            };
        case 'expired':
            return {
                tone: 'warning',
                icon: 'expired',
                alert: true,
                copy: false,
            };
        case 'cancelled':
            return {
                tone: 'neutral',
                icon: 'cancelled',
                alert: false,
                copy: hasText,
            };
        default:
            return null;
    }
}
