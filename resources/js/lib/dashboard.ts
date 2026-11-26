/** "Good morning" / "Good afternoon" / "Good evening" from the visitor's local hour. */
export function greetingFor(hour: number): string {
    if (hour < 12) {
        return 'Good morning';
    }

    return hour < 18 ? 'Good afternoon' : 'Good evening';
}

/** First word of a display name, for the greeting. */
export function firstName(name: string): string {
    return name.trim().split(/\s+/)[0] ?? '';
}
