<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { LayoutTemplate, Pencil, Plus, Search, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import CategoryPanel from '@/components/admin/CategoryPanel.vue';
import CatalogCard from '@/components/admin/CatalogCard.vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import SortHandle from '@/components/admin/SortHandle.vue';
import TemplatePanel from '@/components/admin/TemplatePanel.vue';
import ViewToggle from '@/components/admin/ViewToggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import UnsavedChangesDialog from '@/components/UnsavedChangesDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useAdminList } from '@/composables/useAdminList';
import { useEditPanel } from '@/composables/useEditPanel';
import { useRowDrag } from '@/composables/useRowDrag';
import { useViewMode } from '@/composables/useViewMode';
import type { ActiveFilter } from '@/lib/adminCatalog';
import {
    ACTIVE_FILTERS,
    matchesFilter,
    shortDay,
    upsertRow,
} from '@/lib/adminCatalog';
import { templateIcon } from '@/lib/templateIcons';
import type {
    AdminTemplate,
    AdminTemplatesPageProps,
    CategoryRow,
} from '@/types';

/**
 * Templates and Categories (HLD A7, B5.1, design p18–p21). The catalog is
 * small, so it is listed whole; reordering needs the unfiltered list.
 */
defineOptions({
    layout: { title: 'Templates' },
});

const props = defineProps<AdminTemplatesPageProps>();

function showTab(tab: AdminTemplatesPageProps['tab']): void {
    router.get(window.location.pathname, tab === 'categories' ? { tab } : {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const templates = useAdminList<AdminTemplate>(
    'template',
    () => props.templates,
);
const categories = useAdminList<CategoryRow>(
    'category',
    () => props.categories,
);

const templateView = useViewMode('templates');
const categoryView = useViewMode('categories');

const search = ref('');
const category = ref('all');
const status = ref<ActiveFilter>('all');

const filtered = computed(
    () =>
        search.value.trim() !== '' ||
        category.value !== 'all' ||
        status.value !== 'all',
);
const rows = computed(() =>
    templates.items.value.filter(
        (row) =>
            matchesFilter(row, search.value, status.value) &&
            (category.value === 'all' ||
                String(row.category_id) === category.value),
    ),
);

const templateDrag = useRowDrag((from, to) => void templates.move(from, to));
const categoryDrag = useRowDrag((from, to) => void categories.move(from, to));

const templatePanel = useEditPanel<AdminTemplate>();
const categoryPanel = useEditPanel<CategoryRow>();

/** Category counts follow templates added, moved or removed here. */
function recount(from: number | null, to: number | null): void {
    categories.items.value = categories.items.value.map((c) => ({
        ...c,
        templates_count:
            c.templates_count + (c.id === to ? 1 : 0) - (c.id === from ? 1 : 0),
    }));
}

function savedTemplate(row: AdminTemplate): void {
    const before = templates.items.value.find((t) => t.id === row.id);
    templates.items.value = upsertRow(templates.items.value, row);
    recount(before?.category_id ?? null, row.category_id);
    templatePanel.finish();
}

function savedCategory(row: CategoryRow): void {
    categories.items.value = upsertRow(categories.items.value, row);
    categoryPanel.finish();
}

const templateTarget = ref<AdminTemplate | null>(null);
const categoryTarget = ref<CategoryRow | null>(null);

async function confirmTemplate(): Promise<void> {
    const row = templateTarget.value;

    if (row && (await templates.remove(row.id))) {
        recount(row.category_id, null);
        templateTarget.value = null;

        if (templatePanel.target.value?.row?.id === row.id) {
            templatePanel.finish();
        }
    }
}

async function confirmCategory(): Promise<void> {
    const row = categoryTarget.value;

    if (row && (await categories.remove(row.id))) {
        categoryTarget.value = null;

        if (categoryPanel.target.value?.row?.id === row.id) {
            categoryPanel.finish();
        }
    }
}

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
</script>

<template>
    <Head title="Templates" />

    <PageHeader
        title="Templates"
        description="Admin-written templates carry the AI instructions. Changes apply to new requests immediately; queued ones keep their snapshot."
    >
        <template #actions>
            <Button
                v-if="tab === 'templates'"
                @click="templatePanel.open(null)"
            >
                <Plus class="size-4" />New template
            </Button>
        </template>
    </PageHeader>

    <nav
        aria-label="Template sections"
        class="flex shrink-0 gap-1 border-b border-border"
    >
        <button
            v-for="item in [
                { value: 'templates' as const, label: 'Templates' },
                { value: 'categories' as const, label: 'Categories' },
            ]"
            :key="item.value"
            type="button"
            class="-mb-px border-b-2 px-3 py-2 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
            :class="
                tab === item.value
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="tab === item.value ? 'page' : undefined"
            @click="showTab(item.value)"
        >
            {{ item.label }}
        </button>
    </nav>

    <div
        v-if="tab === 'templates'"
        class="grid grid-cols-1 items-start gap-4"
        :class="
            templatePanel.target.value && 'xl:grid-cols-[minmax(0,1fr)_30rem]'
        "
    >
        <section
            aria-label="Templates"
            class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
        >
            <div
                class="flex flex-col gap-3 border-b border-border p-3 sm:p-4 lg:flex-row lg:items-center"
            >
                <div class="relative min-w-0 flex-1">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        class="pl-9"
                        placeholder="Search templates"
                        aria-label="Search templates"
                    />
                </div>
                <Select v-model="category">
                    <SelectTrigger
                        class="w-full lg:w-48"
                        aria-label="Filter by category"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All categories</SelectItem>
                        <SelectItem
                            v-for="item in categories.items.value"
                            :key="item.id"
                            :value="String(item.id)"
                            >{{ item.name }}</SelectItem
                        >
                    </SelectContent>
                </Select>
                <div
                    class="flex gap-1 rounded-lg bg-muted p-1"
                    role="group"
                    aria-label="Status"
                >
                    <button
                        v-for="option in ACTIVE_FILTERS"
                        :key="option.value"
                        type="button"
                        class="h-8 flex-1 rounded-md px-3 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            status === option.value
                                ? 'bg-card text-foreground shadow-xs'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-pressed="status === option.value"
                        @click="status = option.value"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <ViewToggle
                    :model-value="templateView.view.value"
                    @update:model-value="templateView.setView"
                />
            </div>

            <EmptyState
                v-if="rows.length === 0"
                :icon="LayoutTemplate"
                :title="filtered ? 'No results' : 'No templates yet'"
                :description="
                    filtered
                        ? 'No templates match these filters.'
                        : 'Create the first template to offer it to users.'
                "
            />
            <div
                v-else-if="templateView.view.value === 'list'"
                class="relative overflow-x-auto"
            >
                <table class="w-full min-w-3xl text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">
                                <span class="sr-only">Reorder</span>
                            </th>
                            <th :class="heading">Template</th>
                            <th :class="heading">Category</th>
                            <th :class="heading">Active</th>
                            <th :class="[heading, 'text-right']">Order</th>
                            <th :class="[heading, 'text-right']">
                                Used (30 d)
                            </th>
                            <th :class="heading">Updated</th>
                            <th :class="heading">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="(row, index) in rows"
                            :key="row.id"
                            :class="
                                templateDrag.from.value === index && 'bg-accent'
                            "
                            @dragover="templateDrag.over"
                            @drop.prevent="templateDrag.drop(index)"
                        >
                            <td class="px-3 py-2">
                                <SortHandle
                                    :index="index"
                                    :count="rows.length"
                                    :name="row.name"
                                    :enabled="!filtered"
                                    @move="(to) => templates.move(index, to)"
                                    @dragstart="
                                        (event) =>
                                            templateDrag.start(index, event)
                                    "
                                    @dragend="templateDrag.end"
                                />
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-2.5">
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground"
                                        aria-hidden="true"
                                    >
                                        <component
                                            :is="templateIcon(row.icon)"
                                            class="size-4"
                                        />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="font-medium">
                                            {{ row.name }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ row.slug }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ row.category_name }}
                            </td>
                            <td class="px-3 py-2">
                                <ActiveSwitch
                                    :model-value="row.is_active"
                                    :label="`${row.name} active`"
                                    @update:model-value="
                                        (value) =>
                                            templates.setActive(row.id, value)
                                    "
                                />
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ row.sort_order }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ row.used_30d.toLocaleString('en-US') }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ shortDay(row.updated_at) }} ·
                                {{ row.updated_by }}
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Edit ${row.name}`"
                                        @click="templatePanel.open(row)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Delete ${row.name}`"
                                        @click="templateTarget = row"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul
                v-else
                :class="[
                    'grid grid-cols-1 gap-3 p-3 sm:grid-cols-2 sm:p-4',
                    templatePanel.target.value
                        ? 'xl:grid-cols-1 2xl:grid-cols-2'
                        : 'xl:grid-cols-3',
                ]"
            >
                <CatalogCard
                    v-for="(row, index) in rows"
                    :key="row.id"
                    :title="row.name"
                    :subtitle="row.slug"
                    :active="row.is_active"
                    :class="templateDrag.from.value === index && 'bg-accent'"
                    @toggle="(value) => templates.setActive(row.id, value)"
                    @dragover="templateDrag.over"
                    @drop.prevent="templateDrag.drop(index)"
                >
                    <template #icon>
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground"
                            aria-hidden="true"
                        >
                            <component
                                :is="templateIcon(row.icon)"
                                class="size-4"
                            />
                        </span>
                    </template>
                    <p class="line-clamp-2 text-muted-foreground">
                        {{ row.description }}
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ row.category_name }} · order {{ row.sort_order }} ·
                        {{ row.used_30d.toLocaleString('en-US') }} used (30 d)
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Updated {{ shortDay(row.updated_at) }} ·
                        {{ row.updated_by }}
                    </p>
                    <template #sort>
                        <SortHandle
                            :index="index"
                            :count="rows.length"
                            :name="row.name"
                            :enabled="!filtered"
                            @move="(to) => templates.move(index, to)"
                            @dragstart="
                                (event) => templateDrag.start(index, event)
                            "
                            @dragend="templateDrag.end"
                        />
                    </template>
                    <template #actions>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Edit ${row.name}`"
                            @click="templatePanel.open(row)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Delete ${row.name}`"
                            @click="templateTarget = row"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </template>
                </CatalogCard>
            </ul>
            <p
                v-if="rows.length > 0"
                class="border-t border-border px-4 py-2.5 text-xs text-muted-foreground"
            >
                {{ rows.length }} of
                {{ templates.items.value.length }} templates ·
                {{
                    filtered
                        ? 'Clear the filters to reorder.'
                        : 'Drag the handle or use the arrows to reorder.'
                }}
            </p>
        </section>
        <TemplatePanel
            v-if="templatePanel.target.value"
            :key="templatePanel.target.value.row?.id ?? 'new'"
            :editing="templatePanel.target.value.row"
            :templates="templates.items.value"
            :categories="categories.items.value"
            :limits="limits"
            @close="templatePanel.close"
            @saved="savedTemplate"
            @remove="(row) => (templateTarget = row)"
            @dirty="(value) => (templatePanel.dirty.value = value)"
        />
    </div>

    <div
        v-else
        class="grid grid-cols-1 items-start gap-4"
        :class="
            categoryPanel.target.value && 'xl:grid-cols-[minmax(0,1fr)_22rem]'
        "
    >
        <section
            aria-label="Categories"
            class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4"
            >
                <div>
                    <h2 class="text-[15px] font-semibold">Categories</h2>
                    <p class="text-xs text-muted-foreground">
                        Hidden on the landing page when empty
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <ViewToggle
                        :model-value="categoryView.view.value"
                        @update:model-value="categoryView.setView"
                    />
                    <Button variant="outline" @click="categoryPanel.open(null)">
                        <Plus class="size-4" />New category
                    </Button>
                </div>
            </div>
            <EmptyState
                v-if="categories.items.value.length === 0"
                :icon="LayoutTemplate"
                title="No categories yet"
                description="Templates need a category."
            />
            <div
                v-else-if="categoryView.view.value === 'list'"
                class="relative overflow-x-auto"
            >
                <table class="w-full min-w-md text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">
                                <span class="sr-only">Reorder</span>
                            </th>
                            <th :class="heading">Name</th>
                            <th :class="[heading, 'text-right']">Templates</th>
                            <th :class="heading">Active</th>
                            <th :class="heading">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="(row, index) in categories.items.value"
                            :key="row.id"
                            :class="
                                categoryDrag.from.value === index && 'bg-accent'
                            "
                            @dragover="categoryDrag.over"
                            @drop.prevent="categoryDrag.drop(index)"
                        >
                            <td class="px-3 py-2">
                                <SortHandle
                                    :index="index"
                                    :count="categories.items.value.length"
                                    :name="row.name"
                                    enabled
                                    @move="(to) => categories.move(index, to)"
                                    @dragstart="
                                        (event) =>
                                            categoryDrag.start(index, event)
                                    "
                                    @dragend="categoryDrag.end"
                                />
                            </td>
                            <td class="px-3 py-2 font-medium">
                                {{ row.name }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ row.templates_count }}
                            </td>
                            <td class="px-3 py-2">
                                <ActiveSwitch
                                    :model-value="row.is_active"
                                    :label="`${row.name} active`"
                                    @update:model-value="
                                        (value) =>
                                            categories.setActive(row.id, value)
                                    "
                                />
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Edit ${row.name}`"
                                        @click="categoryPanel.open(row)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Delete ${row.name}`"
                                        :disabled="row.templates_count > 0"
                                        @click="categoryTarget = row"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul
                v-else
                :class="[
                    'grid grid-cols-1 gap-3 p-3 sm:grid-cols-2 sm:p-4',
                    categoryPanel.target.value
                        ? 'xl:grid-cols-2'
                        : 'xl:grid-cols-3',
                ]"
            >
                <CatalogCard
                    v-for="(row, index) in categories.items.value"
                    :key="row.id"
                    :title="row.name"
                    :active="row.is_active"
                    :class="categoryDrag.from.value === index && 'bg-accent'"
                    @toggle="(value) => categories.setActive(row.id, value)"
                    @dragover="categoryDrag.over"
                    @drop.prevent="categoryDrag.drop(index)"
                >
                    <p class="text-muted-foreground">
                        {{ row.templates_count }}
                        {{
                            row.templates_count === 1 ? 'template' : 'templates'
                        }}
                        · order {{ row.sort_order }}
                    </p>
                    <template #sort>
                        <SortHandle
                            :index="index"
                            :count="categories.items.value.length"
                            :name="row.name"
                            enabled
                            @move="(to) => categories.move(index, to)"
                            @dragstart="
                                (event) => categoryDrag.start(index, event)
                            "
                            @dragend="categoryDrag.end"
                        />
                    </template>
                    <template #actions>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Edit ${row.name}`"
                            @click="categoryPanel.open(row)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Delete ${row.name}`"
                            :disabled="row.templates_count > 0"
                            @click="categoryTarget = row"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </template>
                </CatalogCard>
            </ul>
            <p
                class="border-t border-border px-4 py-2.5 text-xs text-muted-foreground"
            >
                Delete is enabled only for categories with no templates.
            </p>
        </section>
        <CategoryPanel
            v-if="categoryPanel.target.value"
            :key="categoryPanel.target.value.row?.id ?? 'new'"
            :editing="categoryPanel.target.value.row"
            :categories="categories.items.value"
            @close="categoryPanel.close"
            @saved="savedCategory"
            @remove="(row) => (categoryTarget = row)"
            @dirty="(value) => (categoryPanel.dirty.value = value)"
        />
    </div>

    <UnsavedChangesDialog :unsaved="templatePanel.unsaved" />
    <UnsavedChangesDialog :unsaved="categoryPanel.unsaved" />
    <ConfirmDelete
        :open="templateTarget !== null"
        :title="`Delete &quot;${templateTarget?.name ?? ''}&quot;?`"
        description="It disappears for new requests. Saved content keeps the template name as a snapshot."
        confirm-label="Delete template"
        :deleting="templates.deleting.value"
        @close="templateTarget = null"
        @confirm="confirmTemplate"
    />
    <ConfirmDelete
        :open="categoryTarget !== null"
        :title="`Delete &quot;${categoryTarget?.name ?? ''}&quot;?`"
        description="The category has no templates. This cannot be undone."
        confirm-label="Delete category"
        :deleting="categories.deleting.value"
        @close="categoryTarget = null"
        @confirm="confirmCategory"
    />
</template>
