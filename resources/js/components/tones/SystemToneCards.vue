<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import type { SystemToneSummary } from '@/types';

/** Read-only system tones so users know what is available (HLD U4, design p22). */
defineProps<{
    tones: SystemToneSummary[];
}>();

/** The site name is an admin setting (General settings), shared on every page. */
const page = usePage();
</script>

<template>
    <section aria-labelledby="system-tones-title" class="flex flex-col gap-3">
        <div
            class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1"
        >
            <h2 id="system-tones-title" class="text-[15px] font-semibold">
                System tones
            </h2>
            <p class="text-xs text-muted-foreground">
                Provided by {{ page.props.name }} · read-only
            </p>
        </div>
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <li
                v-for="tone in tones"
                :key="tone.id"
                class="flex min-w-0 flex-col gap-1 rounded-lg border border-border bg-card p-4 shadow-xs"
            >
                <h3 class="text-sm font-semibold">{{ tone.name }}</h3>
                <p
                    v-if="tone.description"
                    class="text-[13px] text-muted-foreground"
                >
                    {{ tone.description }}
                </p>
            </li>
        </ul>
    </section>
</template>
