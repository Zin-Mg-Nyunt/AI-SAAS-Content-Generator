<script setup lang="ts">
import { LayoutGrid, List } from '@lucide/vue';
import type { ViewMode } from '@/composables/useViewMode';

defineProps<{ modelValue: ViewMode }>();

const emit = defineEmits<{ 'update:modelValue': [mode: ViewMode] }>();

const options = [
    { value: 'list' as const, label: 'List view', icon: List },
    { value: 'card' as const, label: 'Card view', icon: LayoutGrid },
];
</script>

<template>
    <div
        class="flex shrink-0 gap-1 self-start rounded-lg bg-muted p-1"
        role="group"
        aria-label="View"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            class="flex size-8 items-center justify-center rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :class="
                modelValue === option.value
                    ? 'bg-card text-foreground shadow-xs'
                    : 'text-muted-foreground hover:text-foreground'
            "
            :aria-pressed="modelValue === option.value"
            :aria-label="option.label"
            :title="option.label"
            @click="emit('update:modelValue', option.value)"
        >
            <component :is="option.icon" class="size-4" />
        </button>
    </div>
</template>
