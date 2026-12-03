import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, nextTick, ref } from 'vue';
import { useCountUp } from '@/composables/useCountUp';
import { COUNT_UP_MS, countUpValue } from '@/lib/countUp';

describe('countUpValue', () => {
    it('rises in whole numbers and ends exactly on the target', () => {
        const values = Array.from({ length: 31 }, (_, i) =>
            countUpValue(37, 187, (i * COUNT_UP_MS) / 30),
        );

        expect(values[0]).toBe(37);
        expect(values.at(-1)).toBe(187);
        expect(values.every(Number.isInteger)).toBe(true);
        expect(values).toEqual([...values].sort((a, b) => a - b));
        expect(countUpValue(37, 187, COUNT_UP_MS * 2)).toBe(187);
    });
});

describe('useCountUp', () => {
    let reducedMotion = false;
    let frames: FrameRequestCallback[] = [];

    function runFrame(at: number): void {
        const queued = frames;

        frames = [];
        queued.forEach((callback) => callback(at));
    }

    async function setup(animate: boolean) {
        const value = ref(37);
        const scope = effectScope();
        const shown = scope.run(() =>
            useCountUp(
                () => value.value,
                () => animate,
            ),
        )!;

        return { value, shown, scope };
    }

    beforeEach(() => {
        vi.useFakeTimers();
        reducedMotion = false;
        frames = [];
        vi.stubGlobal('window', {
            requestAnimationFrame: (callback: FrameRequestCallback) =>
                frames.push(callback),
            cancelAnimationFrame: () => {},
            matchMedia: () => ({ matches: reducedMotion }),
        });
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('counts up to a raised value when asked to', async () => {
        const { value, shown } = await setup(true);

        value.value = 187;
        await nextTick();
        expect(shown.value).toBe(37);

        runFrame(0); // paints the new data
        runFrame(0);
        runFrame(COUNT_UP_MS / 3);
        expect(shown.value).toBeGreaterThan(37);
        expect(shown.value).toBeLessThan(187);

        runFrame(COUNT_UP_MS);
        expect(shown.value).toBe(187);
        expect(frames).toHaveLength(0);
    });

    it.each([
        ['not asked to animate', false, false, 187],
        ['reduced motion', true, true, 187],
        ['a lower value', true, false, 36],
    ])('shows the value at once: %s', async (_, animate, reduced, next) => {
        reducedMotion = reduced;
        const { value, shown } = await setup(animate);

        value.value = next;
        await nextTick();

        expect(shown.value).toBe(next);
        expect(frames).toHaveLength(0);
    });

    it('still ends on the exact value when frames never run', async () => {
        const { value, shown } = await setup(true);

        value.value = 187;
        await nextTick();
        vi.advanceTimersByTime(COUNT_UP_MS + 300);

        expect(shown.value).toBe(187);
    });
});
