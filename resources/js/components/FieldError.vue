<script setup lang="ts">
import { AlertCircle } from '@lucide/vue';

/** Field error under an input (Design System: danger colour + alert icon). */
defineProps<{
    id: string;
    message?: string;
}>();
</script>

<template>
    <p
        v-if="message"
        :id="id"
        class="flex items-center gap-1 text-[12.5px] text-danger"
    >
        <AlertCircle class="size-3.5 shrink-0" aria-hidden="true" />{{
            message
        }}
    </p>
</template>
