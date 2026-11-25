<script setup lang="ts">
import type { InertiaLinkProps } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import { ArrowUpRight } from '@lucide/vue';

/** Stat card: label 13/500 with icon, value 28/36 tabular, helper line, optional link (Design System "Stat card"). */
defineProps<{
    label: string;
    value: string | number;
    icon?: LucideIcon;
    helper?: string;
    href?: NonNullable<InertiaLinkProps['href']>;
}>();
</script>

<template>
    <div
        class="flex flex-col gap-1 rounded-lg border border-border bg-card p-5 text-card-foreground shadow-xs"
    >
        <div
            class="flex items-center gap-2 text-[13px] font-medium text-muted-foreground"
        >
            <component :is="icon" v-if="icon" class="size-4" />
            <span>{{ label }}</span>
            <Link
                v-if="href"
                :href="href"
                class="ml-auto rounded-sm text-muted-foreground hover:text-link focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :aria-label="`Open ${label}`"
            >
                <ArrowUpRight class="size-4" />
            </Link>
        </div>
        <div class="text-[28px] leading-9 font-semibold tabular-nums">
            {{ typeof value === 'number' ? value.toLocaleString() : value }}
        </div>
        <p v-if="helper" class="text-xs text-subtle-foreground">
            {{ helper }}
        </p>
        <slot />
    </div>
</template>
