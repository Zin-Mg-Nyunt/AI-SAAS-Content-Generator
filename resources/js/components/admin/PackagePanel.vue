<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import EditPanel from '@/components/admin/EditPanel.vue';
import FieldError from '@/components/FieldError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminCatalogActions } from '@/composables/actions/adminCatalog';
import type {
    FieldErrors,
    PackageData,
    PackageFields,
} from '@/lib/adminCatalog';
import {
    parsePriceCents,
    priceInput,
    validatePackage,
} from '@/lib/adminCatalog';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { formatUsd, pricePerCredit } from '@/lib/money';
import type { AdminCreditPackage } from '@/types';

/** Side panel to create or edit a package (design part 2, p3). */
const props = defineProps<{
    /** null creates a package. */
    editing: AdminCreditPackage | null;
    nextSortOrder: number;
}>();

const emit = defineEmits<{
    close: [];
    saved: [row: AdminCreditPackage];
    remove: [row: AdminCreditPackage];
    dirty: [value: boolean];
}>();

const actions = useAdminCatalogActions();
const fields = reactive<PackageFields>({
    name: '',
    credits: '',
    price: '',
    sort_order: '1',
    is_highlighted: false,
    is_active: true,
});
const errors = ref<FieldErrors<PackageFields>>({});
const saving = ref(false);

const row = props.editing;
Object.assign(fields, {
    name: row?.name ?? '',
    credits: row ? String(row.credits) : '',
    price: row ? priceInput(row.price_cents) : '',
    sort_order: String(row?.sort_order ?? props.nextSortOrder),
    is_highlighted: row?.is_highlighted ?? false,
    is_active: row?.is_active ?? true,
});

const initial = JSON.stringify(fields);
watch(fields, () => emit('dirty', JSON.stringify(fields) !== initial));

const cents = computed(() => parsePriceCents(fields.price));
const perCredit = computed(() =>
    cents.value === null
        ? '—'
        : pricePerCredit(cents.value, Number(fields.credits) || 0) || '—',
);
const priceChanged = computed(
    () =>
        props.editing !== null &&
        props.editing.payments_count > 0 &&
        cents.value !== props.editing.price_cents,
);

async function submit(): Promise<void> {
    errors.value = validatePackage(fields);

    if (Object.keys(errors.value).length > 0 || cents.value === null) {
        return;
    }

    const data: PackageData = {
        name: fields.name.trim(),
        credits: Number(fields.credits),
        price_cents: cents.value,
        sort_order: Number(fields.sort_order),
        is_highlighted: fields.is_highlighted,
        is_active: fields.is_active,
    };
    const current = props.editing;
    saving.value = true;
    const result = await actions.savePackage(current?.id ?? null, data);
    saving.value = false;

    if (!result.ok) {
        errors.value = result.errors ?? {};
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    emit('saved', {
        ...data,
        id: current?.id ?? Date.now(),
        currency: 'usd',
        payments_count: current?.payments_count ?? 0,
        deleted_at: null,
    });
}
</script>

<template>
    <EditPanel
        id="package-panel"
        :title="editing ? `Edit package · ${editing.name}` : 'New package'"
        save-label="Save package"
        :saving="saving"
        :can-delete="editing !== null"
        @close="emit('close')"
        @submit="submit"
        @remove="editing && emit('remove', editing)"
    >
        <div class="flex flex-col gap-1.5">
            <Label for="package-name">Name</Label>
            <Input
                id="package-name"
                v-model="fields.name"
                :aria-invalid="Boolean(errors.name)"
                aria-describedby="package-name-error"
            />
            <FieldError id="package-name-error" :message="errors.name" />
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div class="flex flex-col gap-1.5">
                <Label for="package-credits">Credits</Label>
                <Input
                    id="package-credits"
                    v-model="fields.credits"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.credits)"
                    aria-describedby="package-credits-error"
                />
                <FieldError
                    id="package-credits-error"
                    :message="errors.credits"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="package-price">Price (USD)</Label>
                <Input
                    id="package-price"
                    v-model="fields.price"
                    inputmode="decimal"
                    :aria-invalid="Boolean(errors.price)"
                    aria-describedby="package-price-error"
                />
                <FieldError id="package-price-error" :message="errors.price" />
            </div>
        </div>
        <p class="flex justify-between rounded-md bg-muted p-3 text-[13px]">
            <span class="text-muted-foreground"> Per credit (computed) </span>
            <strong class="tabular-nums">{{ perCredit }}</strong>
        </p>
        <div class="flex flex-col gap-1.5">
            <Label for="package-order">Sort order</Label>
            <Input
                id="package-order"
                v-model="fields.sort_order"
                class="w-24"
                inputmode="numeric"
                :aria-invalid="Boolean(errors.sort_order)"
                aria-describedby="package-order-error"
            />
            <FieldError id="package-order-error" :message="errors.sort_order" />
        </div>
        <div class="flex items-center gap-2 text-[13px]">
            <ActiveSwitch v-model="fields.is_highlighted" label="Highlighted" />
            <span>Highlighted</span>
            <span class="text-xs text-muted-foreground">
                accent border on pricing
            </span>
        </div>
        <div class="flex items-center gap-2 text-[13px]">
            <ActiveSwitch v-model="fields.is_active" label="Active" />
            <span>Active</span>
        </div>
        <p
            v-if="priceChanged && editing"
            class="flex gap-2 rounded-md bg-warning-soft p-3 text-[13px] text-warning"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            Changing the price affects new purchases only.
            {{ editing.payments_count }} past payments keep
            {{ formatUsd(editing.price_cents) }}.
        </p>
    </EditPanel>
</template>
