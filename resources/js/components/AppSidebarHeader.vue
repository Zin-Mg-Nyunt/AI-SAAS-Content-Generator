<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import CreditsChip from '@/components/CreditsChip.vue';
import NavUser from '@/components/NavUser.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

/**
 * App top bar (60px, mobile 56px): page title, credits chip, theme toggle, user menu.
 * The admin shell also shows a "Stripe Test Mode" chip.
 */
const props = withDefaults(
    defineProps<{
        title?: string;
        breadcrumbs?: BreadcrumbItem[];
        variant?: 'user' | 'admin';
    }>(),
    {
        title: undefined,
        breadcrumbs: () => [],
        variant: 'user',
    },
);

const page = usePage();

const pageTitle = computed(
    () => props.title ?? props.breadcrumbs.at(-1)?.title ?? '',
);
</script>

<template>
    <header
        class="sticky top-0 z-10 flex h-14 shrink-0 items-center gap-3 border-b border-border bg-card px-4 sm:h-15 sm:px-6"
    >
        <SidebarTrigger class="-ml-1 sm:hidden lg:inline-flex" />
        <h1 class="min-w-0 truncate text-[15px] font-semibold">
            {{ pageTitle }}
        </h1>

        <div class="ml-auto flex shrink-0 items-center gap-2">
            <span
                v-if="variant === 'admin' && page.props.stripeTestMode"
                class="inline-flex h-7 items-center gap-1.5 rounded-full bg-warning-soft px-2.5 text-xs font-medium text-warning"
            >
                <span class="size-1.5 rounded-full bg-warning" />
                <!-- Phones: shorter text, so the page title stays readable. -->
                <span class="sm:hidden" aria-hidden="true">Test</span>
                <span class="sr-only sm:not-sr-only">Stripe Test Mode</span>
            </span>
            <CreditsChip v-if="variant === 'user'" />
            <ThemeToggle />
            <NavUser />
        </div>
    </header>
</template>
