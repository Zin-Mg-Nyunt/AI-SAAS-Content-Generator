import { describe, expect, it } from 'vitest';
import {
    GENERATION_MESSAGES,
    actionForServerStatus,
    applyStreamEvent,
    blocksGenerate,
    canCancel,
    initialGenerationState,
    nextAttemptDelay,
    outputMessage,
} from '@/lib/generationState';

const active = initialGenerationState({
    phase: 'active',
    generationId: 'gen-1',
    serverStatus: 'streaming',
});

describe('generation state (HLD U2, C6, D-028 final)', () => {
    it('maps server statuses to the next step', () => {
        expect(actionForServerStatus('queued')).toBe('poll');
        expect(actionForServerStatus('processing')).toBe('stream');
        expect(actionForServerStatus('streaming')).toBe('stream');
        expect(actionForServerStatus('completed')).toBe('final-stream');
        expect(actionForServerStatus('failed')).toBe('final-stream');
        expect(actionForServerStatus('cancelled')).toBe('final-stream');
        expect(actionForServerStatus('expired')).toBe('expired');
    });

    it('keeps the server status separate from the connection state', () => {
        const lost = { ...active, connection: 'lost' as const };

        expect(lost.serverStatus).toBe('streaming');
        expect(blocksGenerate(lost)).toBe(true);
        expect(canCancel(lost, false)).toBe(false);
        expect(
            canCancel({ ...active, connection: 'reconnecting' }, false),
        ).toBe(false);
        expect(canCancel(active, false)).toBe(true);
        expect(canCancel(active, true)).toBe(false);
    });

    it('blocks Generate from the click until a final status', () => {
        expect(blocksGenerate(initialGenerationState())).toBe(false);
        expect(
            blocksGenerate(initialGenerationState({ phase: 'starting' })),
        ).toBe(true);
        expect(blocksGenerate({ ...active, phase: 'ended' })).toBe(false);
    });

    it('applies events in order, ignores duplicates and keeps text for every outcome', () => {
        let state = applyStreamEvent(active, {
            type: 'chunk',
            seq: 1,
            text: 'A',
        });

        state = applyStreamEvent(state, { type: 'chunk', seq: 1, text: 'A' });
        state = applyStreamEvent(state, { type: 'chunk', seq: 2, text: 'B' });
        expect(state.text).toBe('AB');

        const cancelled = applyStreamEvent(state, {
            type: 'cancelled',
            seq: 3,
            credit: 'charged',
        });

        expect(cancelled).toMatchObject({
            phase: 'ended',
            serverStatus: 'cancelled',
            cancelCredit: 'charged',
            text: 'AB',
        });
        expect(
            applyStreamEvent(cancelled, { type: 'chunk', seq: 4, text: 'C' }),
        ).toBe(cancelled);
    });

    it('returns the A6 U2 message for each state', () => {
        expect(outputMessage({ ...active, serverStatus: 'queued' })).toBe(
            'Waiting…',
        );
        expect(outputMessage({ ...active, serverStatus: 'processing' })).toBe(
            'Generating…',
        );
        expect(outputMessage({ ...active, text: 'x' })).toBeNull();
        expect(outputMessage({ ...active, connection: 'reconnecting' })).toBe(
            'Reconnecting…',
        );
        expect(outputMessage({ ...active, connection: 'lost' })).toBe(
            GENERATION_MESSAGES.connectionLost,
        );

        const ended = { ...active, phase: 'ended' as const };

        expect(
            outputMessage({
                ...ended,
                serverStatus: 'cancelled',
                cancelCredit: 'released',
            }),
        ).toBe('Generation cancelled. No credit was used.');
        expect(
            outputMessage({
                ...ended,
                serverStatus: 'cancelled',
                cancelCredit: 'charged',
            }),
        ).toBe(
            'Generation cancelled. The credit was used because output had already started. The partial text was not saved.',
        );
        expect(
            outputMessage({
                ...ended,
                serverStatus: 'failed',
                failureMessage: 'This AI model is very busy.',
            }),
        ).toBe('This AI model is very busy.');
        expect(outputMessage({ ...ended, serverStatus: 'failed' })).toBe(
            GENERATION_MESSAGES.failed,
        );
        expect(outputMessage({ ...ended, serverStatus: 'expired' })).toBe(
            GENERATION_MESSAGES.expired,
        );
    });

    it('schedules attempts at loss + 2, 6, 14, 30, 60 s and one at once after a refresh', () => {
        const lossAt = 0;

        expect(nextAttemptDelay(lossAt, 0, 0)).toBe(2000);
        expect(nextAttemptDelay(lossAt, 2000, 1)).toBe(4000);
        expect(nextAttemptDelay(lossAt, 6000, 2)).toBe(8000);
        expect(nextAttemptDelay(lossAt, 14000, 3)).toBe(16000);
        expect(nextAttemptDelay(lossAt, 30000, 4)).toBe(30000);
        expect(nextAttemptDelay(lossAt, 60000, 5)).toBeNull();
        // Refresh 20 s after the loss: one attempt now, then +30 s.
        expect(nextAttemptDelay(lossAt, 20000, 0)).toBe(0);
        expect(nextAttemptDelay(lossAt, 20000, 1)).toBe(10000);
    });
});
