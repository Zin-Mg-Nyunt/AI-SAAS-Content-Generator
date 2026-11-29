import { describe, expect, it } from 'vitest';
import {
    outcomeNotice,
    panelConnection,
    panelShowsCancel,
    panelShowsCaret,
    panelView,
} from '@/lib/generationPanel';
import { initialGenerationState } from '@/lib/generationState';

describe('panelView (HLD A6 U2, design p6–p11)', () => {
    it('shows the empty state while idle, or the saved owner after a refresh', () => {
        expect(panelView(initialGenerationState(), false)).toBe('empty');
        expect(panelView(initialGenerationState(), true)).toBe('saved');
    });

    it('shows the logo while starting, queued or processing before any text', () => {
        expect(
            panelView(initialGenerationState({ phase: 'starting' }), false),
        ).toBe('logo');
        expect(
            panelView(
                initialGenerationState({
                    phase: 'active',
                    serverStatus: 'queued',
                }),
                false,
            ),
        ).toBe('logo');
        expect(
            panelView(
                initialGenerationState({
                    phase: 'active',
                    serverStatus: 'processing',
                    connection: 'lost',
                }),
                false,
            ),
        ).toBe('logo');
    });

    it('shows the output once text exists, and after any final status', () => {
        expect(
            panelView(
                initialGenerationState({
                    phase: 'active',
                    serverStatus: 'streaming',
                    text: 'Hello',
                }),
                false,
            ),
        ).toBe('output');
        expect(
            panelView(
                initialGenerationState({
                    phase: 'ended',
                    serverStatus: 'cancelled',
                }),
                false,
            ),
        ).toBe('output');
    });

    it('never shows the saved owner over a running generation', () => {
        expect(
            panelView(
                initialGenerationState({
                    phase: 'active',
                    serverStatus: 'streaming',
                    text: 'Hi',
                }),
                true,
            ),
        ).toBe('output');
    });
});

describe('panelConnection and panelShowsCancel (D-021, D-028)', () => {
    it('reports the browser connection only while active', () => {
        expect(
            panelConnection(
                initialGenerationState({
                    phase: 'active',
                    connection: 'reconnecting',
                }),
            ),
        ).toBe('reconnecting');
        expect(
            panelConnection(
                initialGenerationState({ phase: 'ended', connection: 'lost' }),
            ),
        ).toBe('connected');
    });

    it('shows Cancel only once the server reported an active status', () => {
        expect(
            panelShowsCancel(initialGenerationState({ phase: 'starting' })),
        ).toBe(false);
        expect(
            panelShowsCancel(initialGenerationState({ phase: 'active' })),
        ).toBe(true);
        expect(
            panelShowsCancel(initialGenerationState({ phase: 'ended' })),
        ).toBe(false);
    });
});

describe('panelShowsCaret (design p9)', () => {
    const view = { hasText: true, caughtUp: true, notice: false };
    const active = initialGenerationState({
        phase: 'active',
        serverStatus: 'streaming',
    });

    it('shows while text is arriving on a live connection', () => {
        expect(panelShowsCaret(active, view)).toBe(true);
    });

    it('shows while the text is still typing out, even after the end', () => {
        expect(
            panelShowsCaret(initialGenerationState({ phase: 'ended' }), {
                ...view,
                caughtUp: false,
            }),
        ).toBe(true);
    });

    it('hides once typed out after the end', () => {
        expect(
            panelShowsCaret(initialGenerationState({ phase: 'ended' }), view),
        ).toBe(false);
    });

    it('hides while reconnecting or lost, behind an outcome bar, or without text', () => {
        expect(
            panelShowsCaret({ ...active, connection: 'reconnecting' }, view),
        ).toBe(false);
        expect(panelShowsCaret({ ...active, connection: 'lost' }, view)).toBe(
            false,
        );
        expect(
            panelShowsCaret(active, { ...view, caughtUp: false, notice: true }),
        ).toBe(false);
        expect(panelShowsCaret(active, { ...view, hasText: false })).toBe(
            false,
        );
    });
});

describe('outcomeNotice (HLD A6 U2 outcomes, design p11)', () => {
    const ended = (patch: Parameters<typeof initialGenerationState>[0]) =>
        initialGenerationState({ phase: 'ended', ...patch });

    it('shows no bar while active or for Completed', () => {
        expect(
            outcomeNotice(initialGenerationState({ phase: 'active' })),
        ).toBeNull();
        expect(outcomeNotice(ended({ serverStatus: 'completed' }))).toBeNull();
    });

    it('marks Incomplete as cut off with Copy', () => {
        expect(
            outcomeNotice(ended({ serverStatus: 'incomplete', text: 'Part' })),
        ).toMatchObject({
            tone: 'warning',
            title: 'Response cut off',
            copy: true,
            alert: false,
        });
    });

    it('alerts on Failed and Expired; Copy only when text was received', () => {
        expect(
            outcomeNotice(ended({ serverStatus: 'failed', text: 'Some' })),
        ).toMatchObject({ tone: 'danger', alert: true, copy: true });
        expect(outcomeNotice(ended({ serverStatus: 'failed' }))).toMatchObject({
            copy: false,
        });
        expect(outcomeNotice(ended({ serverStatus: 'expired' }))).toMatchObject(
            { tone: 'warning', alert: true, copy: false },
        );
    });

    it('keeps cancelled partial text copyable (D-028)', () => {
        expect(
            outcomeNotice(
                ended({ serverStatus: 'cancelled', text: 'Partial' }),
            ),
        ).toMatchObject({ tone: 'neutral', copy: true });
        expect(
            outcomeNotice(ended({ serverStatus: 'cancelled' })),
        ).toMatchObject({ copy: false });
    });
});
