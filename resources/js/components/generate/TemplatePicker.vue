<script setup lang="ts">
import { Check, ChevronsUpDown } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxGroup,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxLabel,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
} from 'reka-ui';
import { computed } from 'vue';
import { templateIcon } from '@/lib/templateIcons';
import type { TemplateSummary } from '@/types';

/**
 * Searchable template select (HLD U1/U2): type to filter, grouped by category.
 * Shared by Quick Generate and, in A5, the Generate page.
 */
const props = defineProps<{
    id: string;
    templates: TemplateSummary[];
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
}>();

const model = defineModel<number | null>({ required: true });

const groups = computed(() => {
    const byCategory = new Map<string, TemplateSummary[]>();

    for (const template of props.templates) {
        byCategory.set(template.category_name, [
            ...(byCategory.get(template.category_name) ?? []),
            template,
        ]);
    }

    return [...byCategory.entries()].map(([name, templates]) => ({
        name,
        templates,
    }));
});

const selected = computed(
    () =>
        props.templates.find((template) => template.id === model.value) ?? null,
);

const selectedIcon = computed(() =>
    selected.value ? templateIcon(selected.value.icon) : null,
);

function displayValue(id: unknown): string {
    return props.templates.find((template) => template.id === id)?.name ?? '';
}
</script>

<template>
    <ComboboxRoot
        v-model="model"
        :disabled="disabled"
        open-on-click
        reset-search-term-on-blur
    >
        <ComboboxAnchor
            class="flex h-9 w-full items-center gap-2 rounded-md border border-input bg-transparent px-3 shadow-xs transition-[color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50 has-[input:disabled]:cursor-not-allowed has-[input:disabled]:opacity-50 dark:bg-input/30"
            :class="
                invalid &&
                'border-destructive ring-destructive/20 dark:ring-destructive/40'
            "
        >
            <component
                :is="selectedIcon"
                v-if="selectedIcon"
                class="size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <ComboboxInput
                :id="id"
                :display-value="displayValue"
                placeholder="Search templates…"
                class="h-full w-0 min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-muted-foreground disabled:cursor-not-allowed"
                :aria-invalid="invalid ? 'true' : undefined"
                :aria-describedby="describedBy"
            />
            <ComboboxTrigger
                class="text-muted-foreground"
                aria-label="Show templates"
            >
                <ChevronsUpDown class="size-4" />
            </ComboboxTrigger>
        </ComboboxAnchor>

        <ComboboxPortal>
            <ComboboxContent
                position="popper"
                :side-offset="4"
                class="z-50 max-h-72 w-(--reka-combobox-trigger-width) min-w-64 overflow-hidden rounded-md border bg-popover text-popover-foreground shadow-md"
            >
                <ComboboxViewport class="max-h-72 overflow-y-auto p-1">
                    <ComboboxEmpty
                        class="px-2 py-6 text-center text-sm text-muted-foreground"
                    >
                        No templates match.
                    </ComboboxEmpty>
                    <ComboboxGroup v-for="group in groups" :key="group.name">
                        <ComboboxLabel
                            class="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                        >
                            {{ group.name }}
                        </ComboboxLabel>
                        <ComboboxItem
                            v-for="template in group.templates"
                            :key="template.id"
                            :value="template.id"
                            :text-value="template.name"
                            class="relative flex cursor-default items-center gap-2 rounded-sm py-1.5 pr-8 pl-2 text-sm outline-none select-none data-[highlighted]:bg-accent data-[highlighted]:text-accent-foreground"
                        >
                            <component
                                :is="templateIcon(template.icon)"
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {{ template.name }}
                            <ComboboxItemIndicator class="absolute right-2">
                                <Check class="size-4" />
                            </ComboboxItemIndicator>
                        </ComboboxItem>
                    </ComboboxGroup>
                </ComboboxViewport>
            </ComboboxContent>
        </ComboboxPortal>
    </ComboboxRoot>
</template>
