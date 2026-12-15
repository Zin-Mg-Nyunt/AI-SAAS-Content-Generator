<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { CircleAlert } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import BillingSummary from '@/components/billing/BillingSummary.vue';
import CheckoutBanner from '@/components/billing/CheckoutBanner.vue';
import PackageCards from '@/components/billing/PackageCards.vue';
import TransactionHistory from '@/components/billing/TransactionHistory.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useBillingActions } from '@/composables/actions/billing';
import {
    CHECKOUT_POLL_MS,
    CHECKOUT_SLOW_AFTER_MS,
    checkoutBanner,
    purchaseBlockReason,
} from '@/lib/billing';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type {
    BillingPageProps,
    CreditPackage,
    TransactionFilters,
} from '@/types';

/**
 * Credit & Billing (HLD A6 U5, U5a, B3.2, B3.3, design User_Application_Page
 * PDF 2 p1–p5): balance cards, packages (Stripe Checkout in Test Mode),
 * the payment return and the unified transaction history.
 *
 * The success return never adds credits: while the returned payment is
 * Pending the page re-reads it with partial reloads; the server marks it
 * Paid once Stripe confirms it (webhook, or payments:reconcile; D-063).
 */
defineOptions({
    layout: { title: 'Credit & Billing' },
});

const props = defineProps<BillingPageProps>();

const page = usePage();
const billing = useBillingActions();

/** The visitor's clock after mount (dates, date presets, the waiting limit). */
const now = ref<Date | null>(null);
let clock: ReturnType<typeof setInterval> | null = null;

// --- Payment return ----------------------------------------------------------

const banner = computed(() =>
    checkoutBanner(
        props.checkout,
        now.value?.getTime() ?? null,
        page.props.auth.user?.email ?? null,
    ),
);
const justUpdated = ref(false);
let poll: ReturnType<typeof setTimeout> | null = null;
/** A re-read that ends after the visitor left must not start the next one. */
let left = false;

function schedulePoll(): void {
    if (left || poll !== null || props.checkout?.status !== 'pending') {
        return;
    }

    // Slower once past the waiting limit; the payment may still be confirmed.
    const delay =
        banner.value?.kind === 'slow' ? CHECKOUT_POLL_MS * 5 : CHECKOUT_POLL_MS;

    poll = setTimeout(() => {
        poll = null;
        router.reload({
            only: [
                'checkout',
                'balance',
                'totalPurchased',
                'transactions',
                'credits',
            ],
            onFinish: schedulePoll,
        });
    }, delay);
}

watch(
    () => props.checkout,
    (current, previous) => {
        if (
            previous &&
            previous.status === 'pending' &&
            current &&
            current.status === 'paid'
        ) {
            justUpdated.value = true;
            toast.success(`${current.credits} credits added`, {
                description: 'Receipt sent to your email.',
            });
        }
    },
);

onMounted(() => {
    now.value = new Date();
    clock = setInterval(() => {
        now.value = new Date();
    }, CHECKOUT_SLOW_AFTER_MS / 12);

    if (props.checkout?.status === 'cancelled') {
        toast.info('Checkout cancelled', {
            description: "You weren't charged.",
        });
    }

    window.addEventListener('pageshow', backFromStripe);
    schedulePoll();
});

onBeforeUnmount(() => {
    left = true;
    window.removeEventListener('pageshow', backFromStripe);

    if (poll !== null) {
        clearTimeout(poll);
    }

    if (clock !== null) {
        clearInterval(clock);
    }
});

// --- Buying ----------------------------------------------------------------

const selectedId = ref<number | null>(props.selectedPackageId);
const pendingId = ref<number | null>(null);
/** One purchase attempt: a retry of the same package reuses its id (B3.3). */
let attempt: { packageId: number; id: string } | null = null;

const blockReason = computed(() =>
    purchaseBlockReason({
        user: page.props.auth.user,
        maintenance: page.props.maintenance?.enabled ?? false,
    }),
);

/** The browser's Back button can restore this page as it was left, buttons disabled. */
function backFromStripe(event: PageTransitionEvent): void {
    if (event.persisted) {
        pendingId.value = null;
        router.reload();
    }
}

async function buy(pack: CreditPackage): Promise<void> {
    if (pendingId.value !== null || blockReason.value !== null) {
        return;
    }

    selectedId.value = pack.id;
    pendingId.value = pack.id;

    if (attempt?.packageId !== pack.id) {
        attempt = { packageId: pack.id, id: crypto.randomUUID() };
    }

    const result = await billing.checkout(pack.id, attempt.id);

    // On success the browser is on its way to Stripe; keep the buttons disabled.
    if (!result.ok) {
        pendingId.value = null;

        // This attempt is over: the next click is a new purchase (D-053).
        if (result.attemptEnded) {
            attempt = null;
            router.reload();
        }

        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

// --- Transaction filters -----------------------------------------------------

function filterTransactions(patch: Partial<TransactionFilters>): void {
    const next = { ...props.filters, ...patch };
    // Keep the rest of the URL (?package, ?checkout) so the return banner stays.
    const params = new URLSearchParams(window.location.search);

    for (const key of ['page', 'type', 'from', 'to', 'tz']) {
        params.delete(key);
    }

    for (const [key, value] of Object.entries(next)) {
        if (value) {
            params.set(key, value);
        }
    }

    // The days are the visitor's own calendar days (D-030).
    const day = next.from ?? next.to;

    if (day) {
        const offset = new Date(`${day}T00:00:00`).getTimezoneOffset();
        params.set('tz', String(-offset));
    }

    router.get(window.location.pathname, Object.fromEntries(params.entries()), {
        only: ['transactions', 'filters'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}
</script>

<template>
    <Head title="Credit & Billing" />

    <PageHeader
        title="Credit & Billing"
        description="One-time credit packs in USD. 1 credit per completed generation; failed or cut-off ones are free."
    >
        <template v-if="page.props.stripeTestMode" #actions>
            <p
                class="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-3 py-1 text-xs font-medium"
            >
                <CircleAlert class="size-3.5 text-warning" aria-hidden="true" />
                Demo payments: use Stripe test cards, no real money is charged
            </p>
        </template>
    </PageHeader>

    <CheckoutBanner v-if="banner" :banner="banner" />

    <BillingSummary
        :balance="balance"
        :total-purchased="totalPurchased"
        :just-updated="justUpdated"
    />

    <PackageCards
        :packages="packages"
        :selected-id="selectedId"
        :pending-id="pendingId"
        :block-reason="blockReason"
        @buy="buy"
    />

    <TransactionHistory
        :transactions="transactions"
        :filters="filters"
        :now="now"
        @change="filterTransactions"
    />
</template>
