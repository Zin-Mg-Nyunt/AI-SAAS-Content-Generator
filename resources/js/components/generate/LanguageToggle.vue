<script setup lang="ts">
import { ToggleGroupItem, ToggleGroupRoot } from 'reka-ui';
import { LANGUAGE_LABELS } from '@/lib/dashboard';
import type { OutputLanguage } from '@/types';

/** English / Burmese output language (HLD U1/U2): a segmented control, one always chosen. */
defineProps<{
    disabled?: boolean;
}>();

const model = defineModel<OutputLanguage>({ required: true });

const languages: OutputLanguage[] = ['en', 'my'];

function select(value: unknown): void {
    if (value === 'en' || value === 'my') {
        model.value = value;
    }
}
</script>

<template>
    <ToggleGroupRoot
        type="single"
        :model-value="model"
        :disabled="disabled"
        aria-label="Output language"
        class="inline-flex rounded-md border border-border bg-muted/50 p-0.5"
        @update:model-value="select"
    >
        <ToggleGroupItem
            v-for="language in languages"
            :key="language"
            :value="language"
            class="rounded-[5px] px-3 py-1 text-[13px] font-medium text-muted-foreground transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 data-[state=on]:bg-card data-[state=on]:text-foreground data-[state=on]:shadow-xs"
        >
            {{ LANGUAGE_LABELS[language] }}
        </ToggleGroupItem>
    </ToggleGroupRoot>
</template>
