<script setup lang="ts">
import { AlertCircle } from '@lucide/vue';

/** Error banner at the top of an auth form (login errors, suspension). */
defineProps<{
    title: string;
}>();
</script>

<template>
    <div
        role="alert"
        class="flex items-start gap-2 rounded-md border border-danger/30 bg-danger-soft px-3 py-2.5 text-[13px] text-danger"
    >
        <AlertCircle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <div class="flex flex-col gap-0.5">
            <p class="font-medium">{{ title }}</p>
            <slot />
        </div>
    </div>
</template>
