<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import EditPanel from '@/components/admin/EditPanel.vue';
import FieldError from '@/components/FieldError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminCatalogActions } from '@/composables/actions/adminCatalog';
import type { CategoryFields, FieldErrors } from '@/lib/adminCatalog';
import { validateCategory } from '@/lib/adminCatalog';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { CategoryRow } from '@/types';

/** Create or edit a category (HLD B5.1) in the side panel. */
const props = defineProps<{
    editing: CategoryRow | null;
    categories: CategoryRow[];
}>();

const emit = defineEmits<{
    close: [];
    saved: [row: CategoryRow];
    remove: [row: CategoryRow];
    dirty: [value: boolean];
}>();

const actions = useAdminCatalogActions();
const fields = reactive<CategoryFields>({
    name: props.editing?.name ?? '',
    sort_order: String(
        props.editing?.sort_order ??
            Math.max(0, ...props.categories.map((c) => c.sort_order)) + 1,
    ),
    is_active: props.editing?.is_active ?? true,
});
const errors = ref<FieldErrors<CategoryFields>>({});
const saving = ref(false);

const initial = JSON.stringify(fields);
watch(fields, () => emit('dirty', JSON.stringify(fields) !== initial));

async function submit(): Promise<void> {
    const current = props.editing;
    errors.value = validateCategory(
        fields,
        props.categories.filter((c) => c.id !== current?.id).map((c) => c.name),
    );

    if (Object.keys(errors.value).length > 0) {
        return;
    }

    saving.value = true;
    const result = await actions.saveCategory(current?.id ?? null, {
        ...fields,
    });
    saving.value = false;

    if (!result.ok) {
        errors.value = result.errors ?? {};
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    const name = fields.name.trim();
    emit('saved', {
        id: current?.id ?? Date.now(),
        name,
        slug: current?.slug ?? name.toLowerCase().replace(/\s+/g, '-'),
        sort_order: Number(fields.sort_order),
        is_active: fields.is_active,
        templates_count: current?.templates_count ?? 0,
    });
}
</script>

<template>
    <EditPanel
        id="category-panel"
        :title="editing ? `Edit category · ${editing.name}` : 'New category'"
        save-label="Save category"
        :saving="saving"
        :can-delete="editing !== null && editing.templates_count === 0"
        @close="emit('close')"
        @submit="submit"
        @remove="editing && emit('remove', editing)"
    >
        <div class="flex flex-col gap-1.5">
            <Label for="category-name">Name</Label>
            <Input
                id="category-name"
                v-model="fields.name"
                :aria-invalid="Boolean(errors.name)"
                aria-describedby="category-name-error"
            />
            <FieldError id="category-name-error" :message="errors.name" />
        </div>
        <div class="flex flex-col gap-1.5">
            <Label for="category-order">Sort order</Label>
            <Input
                id="category-order"
                v-model="fields.sort_order"
                class="w-24"
                inputmode="numeric"
                :aria-invalid="Boolean(errors.sort_order)"
                aria-describedby="category-order-error"
            />
            <FieldError
                id="category-order-error"
                :message="errors.sort_order"
            />
        </div>
        <div class="flex items-center gap-2 text-[13px]">
            <ActiveSwitch v-model="fields.is_active" label="Active" />
            <span>Active</span>
            <span class="text-xs text-muted-foreground">
                Hidden on the landing page until it has active templates.
            </span>
        </div>
    </EditPanel>
</template>
