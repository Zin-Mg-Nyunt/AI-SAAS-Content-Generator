<script setup lang="ts">
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';

/**
 * One record in an admin card view: the same switch, reorder control and
 * actions as its list row. The card is also the drop target when reordering.
 */
defineProps<{
    title: string;
    subtitle?: string;
    active: boolean;
}>();

const emit = defineEmits<{ toggle: [active: boolean] }>();
</script>

<template>
    <li
        class="flex min-w-0 flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-xs"
    >
        <div class="flex items-start gap-2.5">
            <slot name="icon" />
            <div class="min-w-0 flex-1">
                <h3 class="text-sm font-semibold break-words">{{ title }}</h3>
                <p
                    v-if="subtitle"
                    class="text-xs break-words text-muted-foreground"
                >
                    {{ subtitle }}
                </p>
            </div>
            <ActiveSwitch
                :model-value="active"
                :label="`${title} active`"
                @update:model-value="(value) => emit('toggle', value)"
            />
        </div>
        <div class="flex-1 text-[13px]">
            <slot />
        </div>
        <div
            class="flex items-center justify-between gap-2 border-t border-border pt-2"
        >
            <slot name="sort" />
            <div class="flex justify-end">
                <slot name="actions" />
            </div>
        </div>
    </li>
</template>
