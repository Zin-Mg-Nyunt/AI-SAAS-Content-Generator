import { describe, expect, it } from 'vitest';
import { FOLLOW_THRESHOLD_PX, isNearBottom } from '@/lib/followScroll';

describe('isNearBottom (HLD A6 U2 auto-scroll)', () => {
    it('follows at the end and within the threshold', () => {
        expect(
            isNearBottom({
                scrollTop: 600,
                clientHeight: 400,
                scrollHeight: 1000,
            }),
        ).toBe(true);
        expect(
            isNearBottom({
                scrollTop: 600 - FOLLOW_THRESHOLD_PX,
                clientHeight: 400,
                scrollHeight: 1000,
            }),
        ).toBe(true);
    });

    it('stops following once the user scrolled up', () => {
        expect(
            isNearBottom({
                scrollTop: 300,
                clientHeight: 400,
                scrollHeight: 1000,
            }),
        ).toBe(false);
    });
});
