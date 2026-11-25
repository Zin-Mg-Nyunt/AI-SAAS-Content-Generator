<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';

/** Empty state: tinted icon, title, one-line description, optional action in the default slot. */
defineProps<{
    title: string;
    description?: string;
    icon?: LucideIcon;
}>();
</script>

<template>
    <div
        class="flex flex-col items-center justify-center gap-2 px-6 py-12 text-center"
    >
        <div
            v-if="icon"
            class="mb-1 flex size-12 items-center justify-center rounded-full bg-accent text-accent-foreground"
        >
            <component :is="icon" class="size-5" />
        </div>
        <h3 class="text-[15px] font-semibold">{{ title }}</h3>
        <p v-if="description" class="max-w-sm text-sm text-muted-foreground">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-2">
            <slot />
        </div>
    </div>
</template>
