<script setup lang="ts">
import { Coins, Info, Package } from '@lucide/vue';
import { computed } from 'vue';
import { useCountUp } from '@/composables/useCountUp';
import type { CreditBalance } from '@/types';

/**
 * The three cards (HLD U5, design p1): Available Credits (balance minus
 * reserved), Total Credits Purchased (Paid purchases, G-38) and how credits
 * work. Numbers come from the server, never computed here. After a confirmed
 * payment the two credit numbers count up to their new values (screen readers
 * get only the final number).
 */
const props = defineProps<{
    balance: CreditBalance;
    totalPurchased: number;
    /** Just raised by a confirmed payment (design p3: "· just updated"). */
    justUpdated: boolean;
}>();

const available = useCountUp(
    () => props.balance.available,
    () => props.justUpdated,
);
const purchased = useCountUp(
    () => props.totalPurchased,
    () => props.justUpdated,
);

const availableNote = computed(() => {
    const reserved = props.balance.reserved;
    const base =
        reserved === 0
            ? 'Balance minus reserved'
            : `${reserved} ${reserved === 1 ? 'credit' : 'credits'} reserved for the running generation`;

    return props.justUpdated ? `${base} · just updated` : base;
});
</script>

<template>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <section
            aria-labelledby="billing-available"
            class="rounded-lg border border-primary/15 bg-accent p-5"
        >
            <h2
                id="billing-available"
                class="flex items-center gap-2 text-[13px] font-medium text-accent-foreground"
            >
                <Coins class="size-4" aria-hidden="true" />
                Available Credits
            </h2>
            <p
                class="mt-2 text-4xl font-semibold tracking-tight text-accent-foreground tabular-nums"
            >
                <span aria-hidden="true">{{ available.toLocaleString() }}</span>
                <span class="sr-only" aria-live="polite">{{
                    balance.available.toLocaleString()
                }}</span>
            </p>
            <p class="mt-1 text-[13px] text-accent-foreground/80">
                {{ availableNote }}
            </p>
        </section>

        <section
            aria-labelledby="billing-purchased"
            class="rounded-lg border border-border bg-card p-5 shadow-xs"
        >
            <h2
                id="billing-purchased"
                class="flex items-center gap-2 text-[13px] font-medium text-muted-foreground"
            >
                <Package class="size-4" aria-hidden="true" />
                Total Credits Purchased
            </h2>
            <p class="mt-2 text-4xl font-semibold tracking-tight tabular-nums">
                <span aria-hidden="true">{{ purchased.toLocaleString() }}</span>
                <span class="sr-only">{{
                    totalPurchased.toLocaleString()
                }}</span>
            </p>
            <p class="mt-1 text-[13px] text-muted-foreground">
                From successful (Paid) purchases
            </p>
        </section>

        <section
            aria-labelledby="billing-how"
            class="rounded-lg border border-border bg-card p-5 shadow-xs"
        >
            <h2
                id="billing-how"
                class="flex items-center gap-2 text-[13px] font-medium text-muted-foreground"
            >
                <Info class="size-4" aria-hidden="true" />
                How credits work
            </h2>
            <ul
                class="mt-3 flex list-disc flex-col gap-1 pl-5 text-[13px] text-foreground/90"
            >
                <li>1 credit is reserved when you press Generate</li>
                <li>Charged only when content completes</li>
                <li>Credits are added only after Stripe confirms payment</li>
            </ul>
        </section>
    </div>
</template>
