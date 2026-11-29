/**
 * Link addresses typed in the editor (HLD U3a toolbar "link"). Accepts
 * http(s) and mailto addresses; a bare domain gets https://. Anything else
 * (javascript:, data:, spaces only) is refused, so no unsafe link reaches
 * the saved HTML (the server sanitises again, C7.4).
 */
export function normaliseLinkUrl(input: string): string | null {
    const value = input.trim();

    if (value === '' || /\s/.test(value)) {
        return null;
    }

    if (/^mailto:[^@\s]+@[^@\s]+\.[^@\s]+$/i.test(value)) {
        return value;
    }

    const candidate = /^[a-z][a-z\d+.-]*:/i.test(value)
        ? value
        : `https://${value}`;

    try {
        const url = new URL(candidate);

        if (url.protocol !== 'http:' && url.protocol !== 'https:') {
            return null;
        }

        return url.hostname.includes('.') || url.hostname === 'localhost'
            ? url.toString()
            : null;
    } catch {
        return null;
    }
}
