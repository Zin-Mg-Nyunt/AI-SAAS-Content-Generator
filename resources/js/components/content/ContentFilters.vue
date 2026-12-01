<script setup lang="ts">
import { Search } from '@lucide/vue';
import DateFilter from '@/components/content/DateFilter.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ContentFilterOption, ContentHistoryFilters } from '@/types';

/**
 * Content History search and filters (HLD U3, B4.1, design p16/p18):
 * search (prompt and text), Template, Tone, date, and Clear filters while
 * any is set. Deleted templates and tones keep their snapshot names.
 */
defineProps<{
    filters: ContentHistoryFilters;
    options: { templates: ContentFilterOption[]; tones: ContentFilterOption[] };
    now: Date | null;
    active: boolean;
}>();

const search = defineModel<string>('search', { required: true });

const emit = defineEmits<{
    change: [patch: Partial<ContentHistoryFilters>];
    clear: [];
}>();

/** reka Select values can't be empty: "all" stands for no filter. */
const ALL = 'all';

function optionLabel(option: ContentFilterOption): string {
    return option.available
        ? option.label
        : `${option.label} (no longer available)`;
}
</script>

<template>
    <div
        class="grid grid-cols-1 gap-2 border-b border-border p-3 sm:grid-cols-2 sm:p-4 lg:flex lg:items-center"
        role="search"
        aria-label="Search and filter content"
    >
        <div class="relative min-w-0 sm:col-span-2 lg:flex-1">
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                v-model="search"
                type="search"
                class="pl-9"
                placeholder="Search prompts and content"
                aria-label="Search prompts and content"
            />
        </div>

        <Select
            :model-value="filters.template ?? ALL"
            @update:model-value="
                (value) =>
                    emit('change', {
                        template: value === ALL ? null : String(value),
                    })
            "
        >
            <SelectTrigger class="w-full lg:w-44" aria-label="Template">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem :value="ALL">All templates</SelectItem>
                <SelectItem
                    v-for="option in options.templates"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ optionLabel(option) }}
                </SelectItem>
            </SelectContent>
        </Select>

        <Select
            :model-value="filters.tone ?? ALL"
            @update:model-value="
                (value) =>
                    emit('change', {
                        tone: value === ALL ? null : String(value),
                    })
            "
        >
            <SelectTrigger class="w-full lg:w-40" aria-label="Tone">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem :value="ALL">All tones</SelectItem>
                <SelectItem
                    v-for="option in options.tones"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ optionLabel(option) }}
                </SelectItem>
            </SelectContent>
        </Select>

        <div class="flex min-w-0 items-center gap-2 sm:col-span-2 lg:contents">
            <div class="min-w-0 flex-1 lg:flex-none">
                <DateFilter
                    :from="filters.from"
                    :to="filters.to"
                    :now="now"
                    @change="(range) => emit('change', range)"
                />
            </div>
            <Button
                v-if="active"
                variant="ghost"
                class="shrink-0"
                @click="emit('clear')"
            >
                Clear filters
            </Button>
        </div>
    </div>
</template>
