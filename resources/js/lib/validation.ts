/** Shared browser-side checks for instant feedback; the server always validates again. */

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** Laravel's default maximum email length. */
export const EMAIL_MAX_LENGTH = 254;

export function isValidEmail(email: string): boolean {
    return email.length <= EMAIL_MAX_LENGTH && EMAIL_PATTERN.test(email);
}
