<script setup lang="ts">
import { Check, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Input } from '@/components/ui/input';
import { filterTemplates, groupByCategory } from '@/lib/templates';
import { templateIcon } from '@/lib/templateIcons';
import { cn } from '@/lib/utils';
import type { CategoryChip, TemplateSummary } from '@/types';

/**
 * Template browser (HLD U2, design p6): search, category chips and the template
 * list grouped by category. Used in the desktop pane and the phone sheet.
 */
const props = defineProps<{
    templates: TemplateSummary[];
    categories: CategoryChip[];
    selectedId: number | null;
    /** Unique per instance (pane and sheet can both exist). */
    idPrefix: string;
}>();

const emit = defineEmits<{
    select: [template: TemplateSummary];
}>();

const query = ref('');
const categoryId = ref<number | null>(null);
const searchInput = ref<InstanceType<typeof Input> | null>(null);

const groups = computed(() =>
    groupByCategory(
        filterTemplates(props.templates, query.value, categoryId.value),
    ),
);

const chipClass = (active: boolean) =>
    cn(
        'shrink-0 rounded-full border px-3 py-1 text-[13px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
        active
            ? 'border-primary/30 bg-accent text-accent-foreground'
            : 'border-border text-muted-foreground hover:text-foreground',
    );

defineExpose({
    focusSearch: () =>
        (searchInput.value?.$el as HTMLInputElement | undefined)?.focus(),
});
</script>

<template>
    <div class="flex min-h-0 flex-col">
        <div class="flex flex-col gap-3 border-b border-border p-3">
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    :id="`${idPrefix}-search`"
                    ref="searchInput"
                    v-model="query"
                    type="search"
                    placeholder="Search templates"
                    aria-label="Search templates"
                    class="pl-9"
                />
            </div>
            <div
                role="group"
                aria-label="Categories"
                class="flex flex-wrap gap-1.5"
            >
                <button
                    type="button"
                    :class="chipClass(categoryId === null)"
                    :aria-pressed="categoryId === null"
                    @click="categoryId = null"
                >
                    All
                </button>
                <button
                    v-for="category in categories"
                    :key="category.id"
                    type="button"
                    :class="chipClass(categoryId === category.id)"
                    :aria-pressed="categoryId === category.id"
                    @click="categoryId = category.id"
                >
                    {{ category.name }}
                </button>
            </div>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto p-2">
            <p
                v-if="groups.length === 0"
                class="px-3 py-8 text-center text-sm text-muted-foreground"
            >
                No templates match your search.
            </p>
            <section v-for="group in groups" :key="group.category" class="pb-2">
                <h3
                    class="px-3 pt-2 pb-1 text-[11px] font-medium tracking-wide text-muted-foreground uppercase"
                >
                    {{ group.category }}
                </h3>
                <ul class="flex flex-col gap-0.5">
                    <li v-for="template in group.templates" :key="template.id">
                        <button
                            type="button"
                            :aria-pressed="template.id === selectedId"
                            :class="
                                cn(
                                    'flex w-full items-start gap-3 rounded-md px-3 py-2 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    template.id === selectedId
                                        ? 'bg-accent'
                                        : 'hover:bg-accent/60',
                                )
                            "
                            @click="emit('select', template)"
                        >
                            <span
                                class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-md border border-border bg-card text-muted-foreground"
                                aria-hidden="true"
                            >
                                <component
                                    :is="templateIcon(template.icon)"
                                    class="size-4"
                                />
                            </span>
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span class="text-sm font-medium">{{
                                    template.name
                                }}</span>
                                <span class="text-xs text-muted-foreground">{{
                                    template.description
                                }}</span>
                            </span>
                            <Check
                                v-if="template.id === selectedId"
                                class="mt-1 size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                        </button>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
