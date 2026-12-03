<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import EditPanel from '@/components/admin/EditPanel.vue';
import FieldError from '@/components/FieldError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminCatalogActions } from '@/composables/actions/adminCatalog';
import type { FieldErrors, ToneAdminFields } from '@/lib/adminCatalog';
import { validateTone } from '@/lib/adminCatalog';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AdminSystemTone } from '@/types';

/** Create or edit a system tone (fields G-11) in the side panel. */
const props = defineProps<{
    editing: AdminSystemTone | null;
    nextSortOrder: number;
    styleMax: number;
}>();

const emit = defineEmits<{
    close: [];
    saved: [row: AdminSystemTone];
    remove: [row: AdminSystemTone];
    dirty: [value: boolean];
}>();

const actions = useAdminCatalogActions();
const fields = reactive<ToneAdminFields>({
    name: props.editing?.name ?? '',
    description: props.editing?.description ?? '',
    style_instructions: props.editing?.style_instructions ?? '',
    sample_content: props.editing?.sample_content ?? '',
    sort_order: String(props.editing?.sort_order ?? props.nextSortOrder),
    is_active: props.editing?.is_active ?? true,
});
const errors = ref<FieldErrors<ToneAdminFields>>({});
const saving = ref(false);

const initial = JSON.stringify(fields);
watch(fields, () => emit('dirty', JSON.stringify(fields) !== initial));

async function submit(): Promise<void> {
    errors.value = validateTone(fields, props.styleMax);

    if (Object.keys(errors.value).length > 0) {
        return;
    }

    const current = props.editing;
    saving.value = true;
    const result = await actions.saveTone(current?.id ?? null, { ...fields });
    saving.value = false;

    if (!result.ok) {
        errors.value = result.errors ?? {};
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    emit('saved', {
        id: current?.id ?? Date.now(),
        name: fields.name.trim(),
        description: fields.description.trim() || null,
        style_instructions: fields.style_instructions.trim(),
        sample_content: fields.sample_content.trim() || null,
        sort_order: Number(fields.sort_order),
        is_active: fields.is_active,
        updated_at: new Date().toISOString(),
    });
}

const textarea =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive';
</script>

<template>
    <EditPanel
        id="tone-panel"
        :title="editing ? `Edit tone · ${editing.name}` : 'New tone'"
        save-label="Save tone"
        :saving="saving"
        :can-delete="editing !== null"
        @close="emit('close')"
        @submit="submit"
        @remove="editing && emit('remove', editing)"
    >
        <p class="text-xs text-muted-foreground">
            Saved changes apply to new generations only and are audited.
        </p>
        <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-3">
            <div class="flex flex-col gap-1.5">
                <Label for="tone-name">Name</Label>
                <Input
                    id="tone-name"
                    v-model="fields.name"
                    :aria-invalid="Boolean(errors.name)"
                    aria-describedby="tone-name-error"
                />
                <FieldError id="tone-name-error" :message="errors.name" />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="tone-order">Sort order</Label>
                <Input
                    id="tone-order"
                    v-model="fields.sort_order"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.sort_order)"
                    aria-describedby="tone-order-error"
                />
                <FieldError
                    id="tone-order-error"
                    :message="errors.sort_order"
                />
            </div>
        </div>

        <div class="flex flex-col gap-1.5">
            <Label for="tone-description">
                Description (optional · shown to users)
            </Label>
            <Input id="tone-description" v-model="fields.description" />
        </div>

        <div class="flex flex-col gap-1.5">
            <div class="flex justify-between gap-2">
                <Label for="tone-style">Style instructions</Label>
                <span class="text-xs text-muted-foreground tabular-nums">
                    {{ fields.style_instructions.length }} /
                    {{ styleMax.toLocaleString('en-US') }}
                </span>
            </div>
            <textarea
                id="tone-style"
                v-model="fields.style_instructions"
                rows="5"
                :class="textarea"
                :aria-invalid="Boolean(errors.style_instructions)"
                aria-describedby="tone-style-error"
            />
            <p class="text-xs text-muted-foreground">
                Not shown to users. Sent with the template's prompt.
            </p>
            <FieldError
                id="tone-style-error"
                :message="errors.style_instructions"
            />
        </div>

        <div class="flex flex-col gap-1.5">
            <Label for="tone-sample">Sample content (optional)</Label>
            <textarea
                id="tone-sample"
                v-model="fields.sample_content"
                rows="3"
                :class="textarea"
            />
        </div>

        <div class="flex items-center gap-2 text-[13px]">
            <ActiveSwitch v-model="fields.is_active" label="Active" />
            <span>Active</span>
            <span class="text-xs text-muted-foreground">
                Inactive tones disappear from the tone picker.
            </span>
        </div>
    </EditPanel>
</template>
