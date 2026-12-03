<script setup lang="ts">
import {
    CircleCheck,
    CircleX,
    Clock,
    Info,
    RefreshCw,
    WandSparkles,
} from '@lucide/vue';
import { computed } from 'vue';
import NavButton from '@/components/NavButton.vue';
import type { CheckoutBanner } from '@/lib/billing';

/** Payment return banner (HLD U5a, B3.2, design p2–p5). */
const props = defineProps<{
    banner: CheckoutBanner;
}>();

const style = computed(
    () =>
        ({
            confirming: {
                icon: RefreshCw,
                box: 'border-info/30 bg-info-soft',
                tint: 'text-info',
            },
            slow: {
                icon: Clock,
                box: 'border-warning/30 bg-warning-soft',
                tint: 'text-warning',
            },
            confirmed: {
                icon: CircleCheck,
                box: 'border-success/30 bg-success-soft',
                tint: 'text-success',
            },
            failed: {
                icon: CircleX,
                box: 'border-danger/30 bg-danger-soft',
                tint: 'text-danger',
            },
            cancelled: {
                icon: Info,
                box: 'border-info/30 bg-info-soft',
                tint: 'text-info',
            },
        })[props.banner.kind],
);
</script>

<template>
    <div
        class="flex min-w-0 flex-col gap-3 rounded-lg border px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
        :class="style.box"
        :role="banner.kind === 'failed' ? 'alert' : 'status'"
        aria-live="polite"
    >
        <div class="flex min-w-0 items-start gap-3">
            <component
                :is="style.icon"
                class="mt-0.5 size-4 shrink-0"
                :class="[
                    style.tint,
                    banner.kind === 'confirming' && 'motion-safe:animate-spin',
                ]"
                aria-hidden="true"
            />
            <div class="min-w-0 text-[13px] leading-5">
                <p class="font-semibold text-foreground">{{ banner.title }}</p>
                <p class="text-foreground/80">{{ banner.message }}</p>
            </div>
        </div>
        <NavButton
            v-if="banner.kind === 'confirmed'"
            href="/generate"
            variant="outline"
            size="sm"
            class="shrink-0 bg-card"
        >
            <WandSparkles class="size-4" />
            Start generating
        </NavButton>
    </div>
</template>
