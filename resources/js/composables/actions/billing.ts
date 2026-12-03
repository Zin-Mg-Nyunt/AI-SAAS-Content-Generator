import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Credit purchase (HLD U5, B3.2, B3.3; D-014).
 *
 * `checkout` starts one purchase attempt: `purchaseRequestId` is created once
 * per attempt, so a double click or a retry sends the same id and the server
 * reuses the same payment and Checkout Session. On success the browser leaves
 * the page for Stripe; the result is only returned when it did not.
 *
 * Stage D: `router.post('/billing/checkout', { package_id, purchase_request_id })`;
 * the server checks verification, maintenance and the package, inserts or
 * reuses the Pending payment and answers with `Inertia::location()` to the
 * Stripe Checkout URL. Credits are added only by the verified webhook.
 */
export type BillingActions = {
    checkout(
        packageId: number,
        purchaseRequestId: string,
    ): Promise<ActionResult>;
};

const notConnectedActions: BillingActions = {
    checkout: async () => notConnected,
};

let implementation: BillingActions = notConnectedActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerBillingActions(actions: BillingActions): void {
    implementation = actions;
}

export function useBillingActions(): BillingActions {
    return {
        checkout: (packageId, purchaseRequestId) =>
            implementation.checkout(packageId, purchaseRequestId),
    };
}
