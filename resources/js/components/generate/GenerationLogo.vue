<script setup lang="ts">
import { PenLine } from '@lucide/vue';

/**
 * The animated site logo of the Output Box (HLD A6 U2, design p7–p8): shown
 * while queued ("Waiting…") and processing before the first text
 * ("Generating…"). It breathes while the connection is fine and stands still
 * while the browser connection is lost. Users who prefer reduced motion see
 * it still.
 */
defineProps<{
    animated: boolean;
}>();
</script>

<template>
    <span
        class="flex size-14 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-sm transition-opacity"
        :class="animated ? 'logo-breathe' : 'opacity-60'"
        aria-hidden="true"
    >
        <PenLine class="size-6" />
    </span>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .logo-breathe {
        animation: logo-breathe 1.8s ease-in-out infinite;
    }
}

@keyframes logo-breathe {
    0%,
    100% {
        transform: scale(1);
        opacity: 1;
    }
    50% {
        transform: scale(0.92);
        opacity: 0.75;
    }
}
</style>
