<script setup lang="ts">
/** On/off switch (admin design p18); the label names what it switches. */
defineProps<{
    modelValue: boolean;
    label: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
</script>

<template>
    <button
        type="button"
        role="switch"
        class="relative h-5 w-9 shrink-0 rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
        :class="modelValue ? 'bg-primary' : 'bg-input'"
        :aria-checked="modelValue"
        :aria-label="label"
        @click="emit('update:modelValue', !modelValue)"
    >
        <span
            class="absolute top-0.5 left-0.5 size-4 rounded-full bg-white shadow-xs transition-transform"
            :class="modelValue && 'translate-x-4'"
        />
    </button>
</template>
