/** Length of the credit count-up: quick enough not to distract. */
export const COUNT_UP_MS = 900;

/**
 * The whole number shown `elapsed` ms into a count from `from` to `to`
 * (ease-out: fast first, settling at the end). It never passes `to` and is
 * exactly `to` once the duration is over.
 */
export function countUpValue(
    from: number,
    to: number,
    elapsed: number,
    duration: number = COUNT_UP_MS,
): number {
    if (elapsed >= duration) {
        return to;
    }

    const progress = Math.max(0, elapsed) / duration;
    const eased = 1 - (1 - progress) ** 3;

    return Math.round(from + (to - from) * eased);
}
