<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Palette, Pencil, Plus, Search, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import CatalogCard from '@/components/admin/CatalogCard.vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import SortHandle from '@/components/admin/SortHandle.vue';
import TonePanel from '@/components/admin/TonePanel.vue';
import ViewToggle from '@/components/admin/ViewToggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import UnsavedChangesDialog from '@/components/UnsavedChangesDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
import type { AdminSystemTone, AdminTonesPageProps } from '@/types';

/** System tones (HLD A7, B5.2, G-11). Users' custom tones never appear here. */
defineOptions({
    layout: { title: 'Tones' },
});

const props = defineProps<AdminTonesPageProps>();

const tones = useAdminList<AdminSystemTone>('tone', () => props.tones);

const toneView = useViewMode('tones');

const search = ref('');
const status = ref<ActiveFilter>('all');
const filtered = computed(
    () => search.value.trim() !== '' || status.value !== 'all',
);
const rows = computed(() =>
    tones.items.value.filter((row) =>
        matchesFilter(row, search.value, status.value),
    ),
);

const drag = useRowDrag((from, to) => void tones.move(from, to));

const panel = useEditPanel<AdminSystemTone>();
const nextSortOrder = computed(
    () => Math.max(0, ...tones.items.value.map((t) => t.sort_order)) + 1,
);

function saved(row: AdminSystemTone): void {
    tones.items.value = upsertRow(tones.items.value, row);
    panel.finish();
}

const deleteTarget = ref<AdminSystemTone | null>(null);

async function confirmDelete(): Promise<void> {
    if (deleteTarget.value && (await tones.remove(deleteTarget.value.id))) {
        deleteTarget.value = null;
    }
}

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
</script>

<template>
    <Head title="Tones" />

    <PageHeader
        title="System tones"
        description="Tones every user can pick. Users' personal custom tones are separate and never visible to admins."
    >
        <template #actions>
            <Button @click="panel.open(null)">
                <Plus class="size-4" />New tone
            </Button>
        </template>
    </PageHeader>

    <div
        class="grid grid-cols-1 items-start gap-4"
        :class="panel.target.value && 'xl:grid-cols-[minmax(0,1fr)_22rem]'"
    >
        <section
            aria-label="System tones"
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
                        placeholder="Search tones"
                        aria-label="Search tones"
                    />
                </div>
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
                    :model-value="toneView.view.value"
                    @update:model-value="toneView.setView"
                />
            </div>

            <EmptyState
                v-if="rows.length === 0"
                :icon="Palette"
                :title="filtered ? 'No results' : 'No system tones yet'"
                :description="
                    filtered
                        ? 'No tones match these filters.'
                        : 'Create a tone for users to pick.'
                "
            />
            <div
                v-else-if="toneView.view.value === 'list'"
                class="relative overflow-x-auto"
            >
                <table class="w-full min-w-3xl text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">
                                <span class="sr-only">Reorder</span>
                            </th>
                            <th :class="heading">Name</th>
                            <th :class="heading">Description</th>
                            <th :class="heading">Sample</th>
                            <th :class="heading">Active</th>
                            <th :class="[heading, 'text-right']">Order</th>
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
                            :class="drag.from.value === index && 'bg-accent'"
                            @dragover="drag.over"
                            @drop.prevent="drag.drop(index)"
                        >
                            <td class="px-3 py-2">
                                <SortHandle
                                    :index="index"
                                    :count="rows.length"
                                    :name="row.name"
                                    :enabled="!filtered"
                                    @move="(to) => tones.move(index, to)"
                                    @dragstart="
                                        (event) => drag.start(index, event)
                                    "
                                    @dragend="drag.end"
                                />
                            </td>
                            <td class="px-3 py-2 font-medium whitespace-nowrap">
                                {{ row.name }}
                            </td>
                            <td class="max-w-xs px-3 py-2">
                                {{ row.description ?? '—' }}
                            </td>
                            <td class="px-3 py-2">
                                {{ row.sample_content ? 'Yes' : 'No' }}
                            </td>
                            <td class="px-3 py-2">
                                <ActiveSwitch
                                    :model-value="row.is_active"
                                    :label="`${row.name} active`"
                                    @update:model-value="
                                        (value) =>
                                            tones.setActive(row.id, value)
                                    "
                                />
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ row.sort_order }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ shortDay(row.updated_at) }}
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Edit ${row.name}`"
                                        @click="panel.open(row)"
                                    >
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        class="size-8"
                                        :aria-label="`Delete ${row.name}`"
                                        @click="deleteTarget = row"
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
                    panel.target.value ? 'xl:grid-cols-2' : 'xl:grid-cols-3',
                ]"
            >
                <CatalogCard
                    v-for="(row, index) in rows"
                    :key="row.id"
                    :title="row.name"
                    :active="row.is_active"
                    :class="drag.from.value === index && 'bg-accent'"
                    @toggle="(value) => tones.setActive(row.id, value)"
                    @dragover="drag.over"
                    @drop.prevent="drag.drop(index)"
                >
                    <p class="line-clamp-3 text-muted-foreground">
                        {{ row.description ?? 'No description' }}
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Sample: {{ row.sample_content ? 'Yes' : 'No' }} · order
                        {{ row.sort_order }} · updated
                        {{ shortDay(row.updated_at) }}
                    </p>
                    <template #sort>
                        <SortHandle
                            :index="index"
                            :count="rows.length"
                            :name="row.name"
                            :enabled="!filtered"
                            @move="(to) => tones.move(index, to)"
                            @dragstart="(event) => drag.start(index, event)"
                            @dragend="drag.end"
                        />
                    </template>
                    <template #actions>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Edit ${row.name}`"
                            @click="panel.open(row)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Delete ${row.name}`"
                            @click="deleteTarget = row"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </template>
                </CatalogCard>
            </ul>
        </section>

        <TonePanel
            v-if="panel.target.value"
            :key="panel.target.value.row?.id ?? 'new'"
            :editing="panel.target.value.row"
            :next-sort-order="nextSortOrder"
            :style-max="limits.styleMax"
            @close="panel.close"
            @saved="saved"
            @remove="(row) => (deleteTarget = row)"
            @dirty="(value) => (panel.dirty.value = value)"
        />
    </div>

    <UnsavedChangesDialog :unsaved="panel.unsaved" />
    <ConfirmDelete
        :open="deleteTarget !== null"
        :title="`Delete &quot;${deleteTarget?.name ?? ''}&quot;?`"
        description="It disappears from the tone picker. Saved content keeps the tone name as a snapshot."
        confirm-label="Delete tone"
        :deleting="tones.deleting.value"
        @close="deleteTarget = null"
        @confirm="confirmDelete"
    />
</template>
