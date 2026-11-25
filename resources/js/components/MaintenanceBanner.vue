<script setup lang="ts">
import { Wrench } from '@lucide/vue';

/** Full-width maintenance notice (HLD B5.7): landing page and every user page. */
defineProps<{
    message: string;
}>();
</script>

<template>
    <div
        role="status"
        class="flex items-start justify-center gap-2 bg-warning-soft px-4 py-2.5 text-center text-[13px] text-warning sm:items-center"
    >
        <Wrench class="mt-0.5 size-4 shrink-0 sm:mt-0" aria-hidden="true" />
        <p>
            <strong class="font-semibold">Scheduled maintenance:</strong>
            {{ message }}
        </p>
    </div>
</template>
