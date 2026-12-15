import CheckoutController from '@/actions/App/Http/Controllers/CheckoutController';
import { isOk, messageOf, sendJson } from '@/lib/http';

export type CheckoutResult =
    | { ok: true; message: string }
    | {
          ok: false;
          message: string;
          /** The purchase id can't be used again: the next try needs a new one. */
          attemptEnded: boolean;
      };

/**
 * Credit purchase (HLD U5, B3.2, B3.3; D-014, D-053).
 *
 * `checkout` starts one purchase attempt: `purchaseRequestId` is created once
 * per attempt, so a double click or a retry sends the same id and the server
 * reuses the same payment and Checkout Session. On success the browser leaves
 * the page for Stripe. Credits are added only on the server, once
 * Stripe confirms the payment (webhook, or payments:reconcile; D-063).
 */
export type BillingActions = {
    checkout(
        packageId: number,
        purchaseRequestId: string,
    ): Promise<CheckoutResult>;
};

const CHECKOUT_FAILED =
    "We couldn't start the checkout. You haven't been charged. Please try again.";

const serverActions: BillingActions = {
    async checkout(packageId, purchaseRequestId) {
        const answer = await sendJson('post', CheckoutController.url(), {
            package_id: packageId,
            purchase_request_id: purchaseRequestId,
        });
        const url = answer?.data?.checkout_url;

        if (
            !isOk(answer) ||
            typeof url !== 'string' ||
            !url.startsWith('https://')
        ) {
            return {
                ok: false,
                message: messageOf(answer, CHECKOUT_FAILED),
                attemptEnded: ['purchase_ended', 'purchase_complete'].includes(
                    String(answer?.data?.code),
                ),
            };
        }

        window.location.assign(url);

        return { ok: true, message: 'Opening Stripe Checkout…' };
    },
};

let implementation: BillingActions = serverActions;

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
