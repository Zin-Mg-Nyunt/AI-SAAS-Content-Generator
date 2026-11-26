<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue';

defineEmits<{
    click: [];
}>();
</script>

<template>
    <button
        type="button"
        class="inline-flex items-center gap-1.5 self-start rounded-sm text-[13px] font-medium text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        @click="$emit('click')"
    >
        <ArrowLeft class="size-4" aria-hidden="true" />
        Back to log in
    </button>
</template>
