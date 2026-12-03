<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import EditPanel from '@/components/admin/EditPanel.vue';
import FieldError from '@/components/FieldError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminProviderActions } from '@/composables/actions/adminProviders';
import type { ProviderFields } from '@/lib/adminOps';
import { validateProvider } from '@/lib/adminOps';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AdminProvidersPageProps } from '@/types';

type Provider = AdminProvidersPageProps['providers'][number];

/**
 * Add or edit a provider in the side panel (D-036). The stored key is never
 * sent to the browser; the field only writes a new one.
 */
const props = defineProps<{ editing: Provider | null }>();

const emit = defineEmits<{
    close: [];
    saved: [row: Provider];
    dirty: [value: boolean];
}>();

const actions = useAdminProviderActions();
const fields = reactive<ProviderFields>({
    label: props.editing?.label ?? '',
    api_key: '',
    priority: String(props.editing?.priority ?? 1),
    is_enabled: props.editing?.is_enabled ?? true,
});
const errors = ref<Partial<Record<keyof ProviderFields, string>>>({});
const saving = ref(false);

const initial = JSON.stringify(fields);
watch(fields, () => emit('dirty', JSON.stringify(fields) !== initial));

async function submit(): Promise<void> {
    errors.value = validateProvider(fields, props.editing === null);

    if (Object.keys(errors.value).length > 0) {
        return;
    }

    saving.value = true;
    const result = await actions.saveProvider(props.editing?.id ?? null, {
        ...fields,
    });
    saving.value = false;

    if (!result.ok) {
        errors.value = result.errors ?? {};
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    // Only a masked hint is kept; the typed key is dropped here.
    const hint = fields.api_key
        ? 'New key saved'
        : (props.editing?.api_key_hint ?? null);
    fields.api_key = '';
    emit('saved', {
        id: props.editing?.id ?? Date.now(),
        driver: 'gemini',
        label: fields.label.trim(),
        is_enabled: fields.is_enabled,
        priority: Number(fields.priority),
        api_key_hint: hint,
        base_url: props.editing?.base_url ?? null,
        last_test: props.editing?.last_test ?? null,
    });
}
</script>

<template>
    <EditPanel
        id="provider-panel"
        :title="editing ? `Edit provider · ${editing.label}` : 'New provider'"
        save-label="Save provider"
        :saving="saving"
        :can-delete="false"
        @close="emit('close')"
        @submit="submit"
    >
        <p class="text-xs text-muted-foreground">
            Driver: gemini. Only the Gemini driver is available at launch.
        </p>
        <div class="flex flex-col gap-1.5">
            <Label for="provider-label">Label</Label>
            <Input
                id="provider-label"
                v-model="fields.label"
                :aria-invalid="Boolean(errors.label)"
                aria-describedby="provider-label-error"
            />
            <FieldError id="provider-label-error" :message="errors.label" />
        </div>
        <div class="flex flex-col gap-1.5">
            <Label for="provider-key">
                {{ editing ? 'Replace API key' : 'API key' }}
            </Label>
            <Input
                id="provider-key"
                v-model="fields.api_key"
                type="password"
                autocomplete="new-password"
                :placeholder="
                    editing ? 'Leave blank to keep the key' : 'Paste key'
                "
                :aria-invalid="Boolean(errors.api_key)"
                aria-describedby="provider-key-error"
            />
            <p class="text-xs text-muted-foreground">
                <template v-if="editing?.api_key_hint">
                    Current: {{ editing.api_key_hint }}.
                </template>
                Encrypted at rest, never sent back to the browser.
            </p>
            <FieldError id="provider-key-error" :message="errors.api_key" />
        </div>
        <div class="flex flex-col gap-1.5">
            <Label for="provider-priority">Priority</Label>
            <Input
                id="provider-priority"
                v-model="fields.priority"
                class="w-24"
                inputmode="numeric"
                :aria-invalid="Boolean(errors.priority)"
                aria-describedby="provider-priority-error"
            />
            <FieldError
                id="provider-priority-error"
                :message="errors.priority"
            />
        </div>
        <div class="flex items-center gap-2 text-[13px]">
            <ActiveSwitch v-model="fields.is_enabled" label="Enabled" />
            <span>Enabled</span>
        </div>
    </EditPanel>
</template>
