<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Info, Package, Pencil, Plus, Star } from '@lucide/vue';
import { computed, ref } from 'vue';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import CatalogCard from '@/components/admin/CatalogCard.vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import PackagePanel from '@/components/admin/PackagePanel.vue';
import SortHandle from '@/components/admin/SortHandle.vue';
import ViewToggle from '@/components/admin/ViewToggle.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import UnsavedChangesDialog from '@/components/UnsavedChangesDialog.vue';
import { Button } from '@/components/ui/button';
import { useAdminList } from '@/composables/useAdminList';
import { useEditPanel } from '@/composables/useEditPanel';
import { useRowDrag } from '@/composables/useRowDrag';
import { useViewMode } from '@/composables/useViewMode';
import { upsertRow } from '@/lib/adminCatalog';
import { formatUsd, pricePerCredit } from '@/lib/money';
import type { AdminCreditPackage, AdminPackagesPageProps } from '@/types';

/**
 * Credit Packages (HLD A7): soft delete, one highlighted package, price
 * changes never affect past payments.
 */
defineOptions({
    layout: { title: 'Credit Packages' },
});

const props = defineProps<AdminPackagesPageProps>();

const packages = useAdminList<AdminCreditPackage>(
    'package',
    () => props.packages,
);
const drag = useRowDrag((from, to) => void packages.move(from, to));

const packageView = useViewMode('packages');

const panel = useEditPanel<AdminCreditPackage>();
const nextSortOrder = computed(
    () => Math.max(0, ...packages.items.value.map((p) => p.sort_order)) + 1,
);

function saved(row: AdminCreditPackage): void {
    packages.items.value = upsertRow(packages.items.value, row);
    panel.finish();
}

const deleteTarget = ref<AdminCreditPackage | null>(null);

async function confirmDelete(): Promise<void> {
    const row = deleteTarget.value;

    if (row && (await packages.remove(row.id))) {
        deleteTarget.value = null;
        panel.finish();
    }
}

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
</script>

<template>
    <Head title="Credit Packages" />

    <PageHeader
        title="Credit Packages"
        description="One-time packs in USD. Price changes never affect past payments — each payment keeps a snapshot."
    >
        <template #actions>
            <Button @click="panel.open(null)">
                <Plus class="size-4" />New package
            </Button>
        </template>
    </PageHeader>

    <p class="flex gap-2 rounded-lg bg-info-soft p-3 text-[13px] text-info">
        <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        Initial portfolio pricing (seeded, editable). Not validated commercial
        pricing.
    </p>

    <div
        class="grid grid-cols-1 items-start gap-4"
        :class="panel.target.value && 'xl:grid-cols-[minmax(0,1fr)_22rem]'"
    >
        <section
            aria-label="Packages"
            class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
        >
            <div class="flex justify-end border-b border-border p-3">
                <ViewToggle
                    :model-value="packageView.view.value"
                    @update:model-value="packageView.setView"
                />
            </div>
            <EmptyState
                v-if="packages.items.value.length === 0"
                :icon="Package"
                title="No packages yet"
                description="Users can't buy credits until there is an active package."
            />
            <div
                v-else-if="packageView.view.value === 'list'"
                class="relative overflow-x-auto"
            >
                <table class="w-full min-w-2xl text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">
                                <span class="sr-only">Reorder</span>
                            </th>
                            <th :class="heading">Package</th>
                            <th :class="[heading, 'text-right']">Credits</th>
                            <th :class="[heading, 'text-right']">Price</th>
                            <th :class="[heading, 'text-right']">Per credit</th>
                            <th :class="heading">Highlighted</th>
                            <th :class="heading">Active</th>
                            <th :class="[heading, 'text-right']">Paid</th>
                            <th :class="heading">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="(row, index) in packages.items.value"
                            :key="row.id"
                            :class="
                                (drag.from.value === index ||
                                    panel.target.value?.row?.id === row.id) &&
                                'bg-accent/60'
                            "
                            @dragover="drag.over"
                            @drop.prevent="drag.drop(index)"
                        >
                            <td class="px-3 py-2">
                                <SortHandle
                                    :index="index"
                                    :count="packages.items.value.length"
                                    :name="row.name"
                                    enabled
                                    @move="(to) => packages.move(index, to)"
                                    @dragstart="
                                        (event) => drag.start(index, event)
                                    "
                                    @dragend="drag.end"
                                />
                            </td>
                            <td class="px-3 py-2 font-medium">
                                {{ row.name }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ row.credits }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ formatUsd(row.price_cents) }}
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{
                                    pricePerCredit(row.price_cents, row.credits)
                                }}
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    v-if="row.is_highlighted"
                                    class="inline-flex items-center gap-1 text-accent-foreground"
                                >
                                    <Star
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />Highlighted
                                </span>
                                <span v-else>—</span>
                            </td>
                            <td class="px-3 py-2">
                                <ActiveSwitch
                                    :model-value="row.is_active"
                                    :label="`${row.name} active`"
                                    @update:model-value="
                                        (value) =>
                                            packages.setActive(row.id, value)
                                    "
                                />
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                {{ row.payments_count }}
                            </td>
                            <td class="px-3 py-2 text-right">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="size-8"
                                    :aria-label="`Edit ${row.name}`"
                                    @click="panel.open(row)"
                                >
                                    <Pencil class="size-4" />
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul
                v-else
                :class="[
                    'grid grid-cols-1 gap-3 p-3 sm:grid-cols-2 sm:p-4',
                    !panel.target.value && 'xl:grid-cols-3',
                ]"
            >
                <CatalogCard
                    v-for="(row, index) in packages.items.value"
                    :key="row.id"
                    :title="row.name"
                    :active="row.is_active"
                    :class="[
                        row.is_highlighted && 'border-primary',
                        (drag.from.value === index ||
                            panel.target.value?.row?.id === row.id) &&
                            'bg-accent/60',
                    ]"
                    @toggle="(value) => packages.setActive(row.id, value)"
                    @dragover="drag.over"
                    @drop.prevent="drag.drop(index)"
                >
                    <p class="text-2xl font-semibold tabular-nums">
                        {{ formatUsd(row.price_cents) }}
                    </p>
                    <p class="text-muted-foreground tabular-nums">
                        {{ row.credits }} credits ·
                        {{ pricePerCredit(row.price_cents, row.credits) }} per
                        credit
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        {{ row.payments_count }} paid · order
                        {{ row.sort_order }}
                    </p>
                    <p
                        v-if="row.is_highlighted"
                        class="mt-1 flex items-center gap-1 text-xs text-accent-foreground"
                    >
                        <Star class="size-3.5" aria-hidden="true" />Highlighted
                    </p>
                    <template #sort>
                        <SortHandle
                            :index="index"
                            :count="packages.items.value.length"
                            :name="row.name"
                            enabled
                            @move="(to) => packages.move(index, to)"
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
                    </template>
                </CatalogCard>
            </ul>
            <p
                class="border-t border-border px-4 py-2.5 text-xs text-muted-foreground"
            >
                Only one package can be highlighted. Deleting a package with
                payments keeps it for history (soft delete).
            </p>
        </section>

        <PackagePanel
            v-if="panel.target.value"
            :key="panel.target.value.row?.id ?? 'new'"
            :editing="panel.target.value.row"
            :next-sort-order="nextSortOrder"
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
        description="It can no longer be bought. Past payments keep their record of it."
        confirm-label="Delete package"
        :deleting="packages.deleting.value"
        @close="deleteTarget = null"
        @confirm="confirmDelete"
    />
</template>
