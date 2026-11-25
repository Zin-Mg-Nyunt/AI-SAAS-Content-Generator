/** Result of a write action (D-014). `message` is shown to the user as a toast. */
export type ActionResult =
    | { ok: true; message: string }
    | { ok: false; message: string };

/** Default result until a feature is connected to the backend (Stage D). */
export const notConnected: ActionResult = {
    ok: false,
    message: 'This action is not connected yet.',
};
