<script setup lang="ts">
import { computed } from 'vue';
import type { StatusDomain, StatusTone } from '@/lib/statuses';
import { resolveStatus } from '@/lib/statuses';

/**
 * Status pill: 22px high, 6px dot + word (Design System "Badge").
 * Pass `label` to add detail, e.g. "Suspended · 7 days".
 */
const props = defineProps<{
    domain: StatusDomain;
    status: string;
    label?: string;
}>();

const definition = computed(() => resolveStatus(props.domain, props.status));

const toneClasses: Record<StatusTone, { pill: string; dot: string }> = {
    success: { pill: 'bg-success-soft text-success', dot: 'bg-success' },
    warning: { pill: 'bg-warning-soft text-warning', dot: 'bg-warning' },
    danger: { pill: 'bg-danger-soft text-danger', dot: 'bg-danger' },
    info: { pill: 'bg-info-soft text-info', dot: 'bg-info' },
    neutral: { pill: 'bg-neutral-soft text-neutral', dot: 'bg-neutral' },
    critical: {
        pill: 'bg-destructive text-destructive-foreground',
        dot: 'bg-destructive-foreground',
    },
};

const classes = computed(() => toneClasses[definition.value.tone]);
</script>

<template>
    <span
        class="inline-flex h-5.5 w-fit shrink-0 items-center gap-1.5 rounded-full px-2 text-xs font-medium whitespace-nowrap"
        :class="classes.pill"
    >
        <span
            class="size-1.5 rounded-full"
            :class="classes.dot"
            aria-hidden="true"
        />
        {{ label ?? definition.label }}
    </span>
</template>
