import { router } from '@inertiajs/vue3';
import type { BillingActions } from '@/composables/actions/billing';

/**
 * Preview-only mock (D-014, D-017): no Stripe. "Checkout" pauses as if the
 * browser went to Stripe and came back paid: it opens the success return,
 * where the mock payment is Pending for a few seconds and then Paid (see
 * app/Dev/Mock/MockBillingPage.php). Nothing is charged or stored.
 */
export const mockBillingActions: BillingActions = {
    async checkout(packageId, purchaseRequestId) {
        await new Promise((resolve) => setTimeout(resolve, 900));

        router.visit(
            `/dev/ui/billing?checkout=success&package=${packageId}&attempt=${encodeURIComponent(purchaseRequestId)}`,
        );

        return { ok: true, message: 'Opening Stripe Checkout…' };
    },
};
