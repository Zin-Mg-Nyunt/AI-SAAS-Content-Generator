/** Admin two-factor helpers (HLD A5, G-22). */

/** A complete authenticator code: exactly six digits. */
export function isCompleteCode(code: string): boolean {
    return /^\d{6}$/.test(code);
}

/** Recovery codes are pasted as given; only surrounding spaces are removed. */
export function normaliseRecoveryCode(code: string): string {
    return code.trim();
}

/**
 * Text of the downloadable recovery-codes file. Contains no secret other than the
 * codes themselves, which the admin is asked to keep safe.
 */
export function recoveryCodesText(siteName: string, codes: string[]): string {
    return [
        `${siteName} admin recovery codes`,
        '',
        'Each code works once. Use one if you lose access to your authenticator app.',
        '',
        ...codes,
        '',
    ].join('\n');
}
