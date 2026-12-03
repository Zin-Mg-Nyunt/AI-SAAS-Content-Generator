<script setup lang="ts">
import { ChevronDown, ChevronUp, GripVertical } from '@lucide/vue';

/**
 * Reorder control: a drag handle for the mouse, and up/down buttons for the
 * keyboard and touch. The row itself is the drop target.
 */
defineProps<{
    index: number;
    count: number;
    name: string;
    /** False while the list is filtered: the order covers the whole list. */
    enabled: boolean;
}>();

const emit = defineEmits<{
    move: [to: number];
    dragstart: [event: DragEvent];
    dragend: [];
}>();

const button =
    'rounded-sm text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-30';
</script>

<template>
    <div class="flex items-center gap-1">
        <span
            class="p-1 text-muted-foreground"
            :class="enabled ? 'cursor-grab' : 'opacity-30'"
            :draggable="enabled"
            aria-hidden="true"
            @dragstart="emit('dragstart', $event)"
            @dragend="emit('dragend')"
        >
            <GripVertical class="size-4" />
        </span>
        <span class="flex flex-col">
            <button
                type="button"
                :class="button"
                :disabled="!enabled || index === 0"
                :aria-label="`Move ${name} up`"
                @click="emit('move', index - 1)"
            >
                <ChevronUp class="size-3.5" />
            </button>
            <button
                type="button"
                :class="button"
                :disabled="!enabled || index === count - 1"
                :aria-label="`Move ${name} down`"
                @click="emit('move', index + 1)"
            >
                <ChevronDown class="size-3.5" />
            </button>
        </span>
    </div>
</template>
