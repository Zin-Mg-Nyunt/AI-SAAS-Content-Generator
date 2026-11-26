<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Coins } from '@lucide/vue';
import { computed } from 'vue';

const page = usePage();

/** Available credits (balance minus reserved); shared from Phase 3. */
const credits = computed(() => page.props.credits);

const unit = computed(() =>
    credits.value?.available === 1 ? 'credit' : 'credits',
);
</script>

<template>
    <span
        v-if="credits"
        class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full bg-accent px-3 text-[13px] font-medium whitespace-nowrap text-accent-foreground tabular-nums"
    >
        <Coins class="size-4" aria-hidden="true" />
        <span>
            {{ credits.available.toLocaleString() }}
            <span class="sr-only min-[400px]:not-sr-only">{{ unit }}</span>
        </span>
    </span>
</template>
