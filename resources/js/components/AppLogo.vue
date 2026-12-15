<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { PenLine } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    /** Small label next to the name, e.g. "Admin" in the admin shell. */
    badge?: string;
    /** Site name to show; defaults to the shared app name. */
    name?: string;
    /** "brand" colours the name with the primary colour (landing navbar). */
    tone?: 'default' | 'brand';
}>();

const page = usePage();
const displayName = computed(() => props.name ?? page.props.name);
/** The logo from Settings → General; the pen icon is the default. */
const logoUrl = computed(() => page.props.logoUrl ?? null);
</script>

<template>
    <img
        v-if="logoUrl"
        :src="logoUrl"
        alt=""
        class="aspect-square size-8 shrink-0 rounded-md object-contain"
    />
    <div
        v-else
        class="flex aspect-square size-8 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground"
    >
        <PenLine class="size-4" />
    </div>
    <div
        class="ml-1 flex min-w-0 flex-1 items-center gap-2 text-left group-data-[collapsible=icon]:hidden"
    >
        <span
            class="truncate text-[15px] leading-tight font-semibold"
            :class="tone === 'brand' ? 'text-link' : ''"
            >{{ displayName }}</span
        >
        <span
            v-if="badge"
            class="rounded-full border border-border bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
        >
            {{ badge }}
        </span>
    </div>
</template>
