<script setup lang="ts">
import { ArrowRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatUsd, pricePerCredit } from '@/lib/money';
import type { CreditPackage } from '@/types';

/**
 * "Buy credits" (HLD U5, B3.3, design p1): active packages; the selected one
 * (from `?package=` or the last click) shows "Continue to payment". Every
 * button is disabled from the first click until the browser leaves for
 * Stripe or an error comes back; `blockReason` disables them all.
 */
defineProps<{
    packages: CreditPackage[];
    selectedId: number | null;
    /** The package whose checkout is starting (spinner). */
    pendingId: number | null;
    blockReason: string | null;
}>();

const emit = defineEmits<{
    buy: [pack: CreditPackage];
}>();
</script>

<template>
    <section aria-labelledby="buy-credits-title" class="flex flex-col gap-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="buy-credits-title" class="text-[17px] font-semibold">
                Buy credits
            </h2>
            <p class="text-xs text-muted-foreground">
                Prices in USD · secure checkout by Stripe
            </p>
        </div>

        <p
            v-if="blockReason"
            id="buy-credits-reason"
            class="rounded-md border border-warning/30 bg-warning-soft px-3 py-2 text-[13px]"
            role="status"
        >
            {{ blockReason }}
        </p>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <article
                v-for="pack in packages"
                :key="pack.id"
                class="flex flex-col gap-4 rounded-lg border bg-card p-5 shadow-xs"
                :class="
                    pack.id === selectedId
                        ? 'border-primary ring-1 ring-primary/30'
                        : 'border-border'
                "
                :aria-current="pack.id === selectedId ? 'true' : undefined"
            >
                <header class="flex items-center justify-between gap-2">
                    <h3 class="text-[15px] font-semibold">{{ pack.name }}</h3>
                    <span
                        v-if="pack.id === selectedId"
                        class="rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground"
                    >
                        Selected
                    </span>
                </header>
                <p class="flex items-baseline gap-1.5">
                    <span
                        class="text-3xl font-semibold tracking-tight tabular-nums"
                        >{{ pack.credits.toLocaleString() }}</span
                    >
                    <span class="text-sm text-muted-foreground">credits</span>
                </p>
                <div class="flex items-baseline justify-between gap-2">
                    <span class="text-lg font-semibold tabular-nums">{{
                        formatUsd(pack.price_cents)
                    }}</span>
                    <span class="text-xs text-subtle-foreground tabular-nums">
                        {{ pricePerCredit(pack.price_cents, pack.credits) }} /
                        credit
                    </span>
                </div>
                <Button
                    class="mt-auto w-full"
                    :variant="pack.id === selectedId ? 'default' : 'outline'"
                    :disabled="blockReason !== null || pendingId !== null"
                    :aria-describedby="
                        blockReason ? 'buy-credits-reason' : undefined
                    "
                    @click="emit('buy', pack)"
                >
                    <Spinner v-if="pendingId === pack.id" class="size-4" />
                    <template v-if="pack.id === selectedId">
                        Continue to payment
                        <ArrowRight
                            v-if="pendingId !== pack.id"
                            class="size-4"
                        />
                    </template>
                    <template v-else>Buy Credits</template>
                </Button>
            </article>
        </div>
    </section>
</template>
