<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Coins } from '@lucide/vue';
import { computed } from 'vue';
import { useNavTarget } from '@/lib/navigation';

/**
 * Top-bar credit balance chip (HLD A6 shell): available credits (balance
 * minus reserved) linking to Credit & Billing.
 */
const page = usePage();
const navTarget = useNavTarget();

/** Available credits (balance minus reserved); shared from Phase 3. */
const credits = computed(() => page.props.credits);
const billing = computed(() => navTarget('/billing'));

const unit = computed(() =>
    credits.value?.available === 1 ? 'credit' : 'credits',
);
</script>

<template>
    <component
        :is="billing.available ? Link : 'span'"
        v-if="credits"
        v-bind="
            billing.available
                ? {
                      href: billing.href,
                      'aria-label': `${credits.available.toLocaleString()} ${unit} available. Open Credit & Billing`,
                  }
                : {}
        "
        class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full bg-accent px-3 text-[13px] font-medium whitespace-nowrap text-accent-foreground tabular-nums"
        :class="
            billing.available &&
            'hover:bg-accent/80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
        "
    >
        <Coins class="size-4" aria-hidden="true" />
        <span>
            {{ credits.available.toLocaleString() }}
            <span class="sr-only min-[400px]:not-sr-only">{{ unit }}</span>
        </span>
    </component>
</template>
