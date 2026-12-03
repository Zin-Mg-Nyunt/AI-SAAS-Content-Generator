<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { showingLabel } from '@/lib/contentHistory';
import type { Paginated } from '@/types';

/**
 * "Showing 1–20 of 26" and the page buttons (Content History p16, Billing
 * p1). Page links come from Laravel's paginator, which keeps the filters.
 */
const props = defineProps<{
    page: Omit<Paginated<unknown>, 'data'>;
}>();

/** Numbered links only: the paginator's first and last links are Previous / Next. */
const numbers = computed(() => props.page.links.slice(1, -1));

const base =
    'inline-flex size-8 items-center justify-center rounded-md text-[13px] tabular-nums focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <nav
        class="flex flex-col items-center justify-between gap-3 px-4 py-3 sm:flex-row sm:px-5"
        aria-label="Pagination"
    >
        <p class="text-[13px] text-muted-foreground">
            {{ showingLabel(page.from, page.to, page.total) }}
        </p>
        <div v-if="page.last_page > 1" class="flex items-center gap-1">
            <component
                :is="page.prev_page_url ? Link : 'span'"
                v-bind="
                    page.prev_page_url
                        ? { href: page.prev_page_url }
                        : { 'aria-disabled': 'true' }
                "
                :class="[
                    base,
                    page.prev_page_url
                        ? 'hover:bg-accent'
                        : 'text-muted-foreground/50',
                ]"
                aria-label="Previous page"
            >
                <ChevronLeft class="size-4" />
            </component>
            <template v-for="link in numbers" :key="link.label">
                <span
                    v-if="link.url === null"
                    :class="[base, 'text-muted-foreground']"
                    >…</span
                >
                <Link
                    v-else
                    :href="link.url"
                    :class="[
                        base,
                        link.active
                            ? 'bg-primary font-medium text-primary-foreground'
                            : 'hover:bg-accent',
                    ]"
                    :aria-current="link.active ? 'page' : undefined"
                >
                    {{ link.label }}
                </Link>
            </template>
            <component
                :is="page.next_page_url ? Link : 'span'"
                v-bind="
                    page.next_page_url
                        ? { href: page.next_page_url }
                        : { 'aria-disabled': 'true' }
                "
                :class="[
                    base,
                    page.next_page_url
                        ? 'hover:bg-accent'
                        : 'text-muted-foreground/50',
                ]"
                aria-label="Next page"
            >
                <ChevronRight class="size-4" />
            </component>
        </div>
    </nav>
</template>
