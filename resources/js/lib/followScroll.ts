/**
 * Auto-scroll for the Output Box (HLD A6 U2): the panel follows the revealed
 * text while the reader is at (or near) the bottom; scrolling up stops
 * following, scrolling back down to the end resumes it.
 */
export const FOLLOW_THRESHOLD_PX = 48;

export function isNearBottom(
    box: { scrollTop: number; clientHeight: number; scrollHeight: number },
    threshold: number = FOLLOW_THRESHOLD_PX,
): boolean {
    return box.scrollHeight - box.scrollTop - box.clientHeight <= threshold;
}
