<script setup lang="ts">
import { ToggleGroupItem, ToggleGroupRoot } from 'reka-ui';
import { computed } from 'vue';
import FieldError from '@/components/FieldError.vue';
import { LENGTH_LABELS } from '@/lib/quickGenerate';
import type { LengthChoice, OutputLength } from '@/types';

/**
 * Short / Medium / Long (D-071): only the lengths the chosen template offers, with what the
 * selected one means for it. Nothing to choose until a template is chosen.
 */
const props = defineProps<{
    id: string;
    choices: LengthChoice[];
    error?: string;
}>();

const model = defineModel<OutputLength>({ required: true });

const amount = computed(
    () => props.choices.find((choice) => choice.value === model.value)?.amount,
);

/** One is always chosen: pressing the selected one again changes nothing. */
function select(value: unknown): void {
    const choice = props.choices.find((item) => item.value === value);

    if (choice) {
        model.value = choice.value;
    }
}
</script>

<template>
    <div class="flex min-w-0 flex-col gap-1.5">
        <span :id="`${id}-label`" class="text-sm font-medium">
            Output length
        </span>
        <div
            v-if="choices.length > 0"
            class="flex flex-wrap items-center gap-x-3 gap-y-1"
        >
            <ToggleGroupRoot
                type="single"
                :model-value="model"
                :aria-labelledby="`${id}-label`"
                :aria-describedby="`${id}-amount ${id}-error`"
                class="inline-flex rounded-md border border-border bg-muted/50 p-0.5"
                @update:model-value="select"
            >
                <ToggleGroupItem
                    v-for="choice in choices"
                    :key="choice.value"
                    :value="choice.value"
                    class="rounded-[5px] px-3 py-1 text-[13px] font-medium text-muted-foreground transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-[state=on]:bg-card data-[state=on]:text-foreground data-[state=on]:shadow-xs"
                >
                    {{ LENGTH_LABELS[choice.value] }}
                </ToggleGroupItem>
            </ToggleGroupRoot>
            <span :id="`${id}-amount`" class="text-xs text-muted-foreground">
                {{ amount }}
            </span>
        </div>
        <p v-else class="py-1.5 text-[13px] text-muted-foreground">
            Choose a template first.
        </p>
        <FieldError :id="`${id}-error`" :message="error" />
    </div>
</template>
