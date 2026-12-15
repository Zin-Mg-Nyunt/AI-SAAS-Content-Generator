<script setup lang="ts">
import { Lock } from '@lucide/vue';
import { reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import EditPanel from '@/components/admin/EditPanel.vue';
import FieldError from '@/components/FieldError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminProviderActions } from '@/composables/actions/adminProviders';
import type { ModelFields } from '@/lib/adminOps';
import { validateModel } from '@/lib/adminOps';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AiModel, AvailableModel } from '@/types';

/** Add or edit a model in the side panel (HLD A7 Configuration, D-036). */
const props = defineProps<{
    editing: AiModel | null;
    /** The config model to create when `editing` is null. */
    settingUp: AvailableModel | null;
    models: AiModel[];
    limits: { timeoutMin: number; timeoutMax: number };
}>();

const emit = defineEmits<{
    close: [];
    saved: [row: AiModel];
    dirty: [value: boolean];
}>();

const actions = useAdminProviderActions();
const text = (value: number | null | undefined) =>
    value === null || value === undefined ? '' : String(value);
const fields = reactive<ModelFields>({
    model_id: props.editing?.model_id ?? props.settingUp?.model_id ?? '',
    label: props.editing?.label ?? '',
    is_enabled: props.editing?.is_enabled ?? true,
    user_description: props.editing?.user_description ?? '',
    max_concurrency: text(props.editing?.max_concurrency ?? 1),
    rpm_limit: text(props.editing?.rpm_limit),
    tpm_limit: text(props.editing?.tpm_limit),
    rpd_limit: text(props.editing?.rpd_limit),
    first_token_timeout_s: text(props.editing?.first_token_timeout_s ?? 20),
    en: props.editing?.languages.includes('en') ?? true,
    my: props.editing?.languages.includes('my') ?? false,
});
const errors = ref<Partial<Record<keyof ModelFields, string>>>({});
const saving = ref(false);

const initial = JSON.stringify(fields);
watch(fields, () => emit('dirty', JSON.stringify(fields) !== initial));

const limit = (value: string) => (value.trim() === '' ? null : Number(value));

async function submit(): Promise<void> {
    errors.value = validateModel(fields, {
        takenIds: props.models
            .filter((m) => m.id !== props.editing?.id)
            .map((m) => m.model_id),
        ...props.limits,
    });

    if (Object.keys(errors.value).length > 0) {
        return;
    }

    saving.value = true;
    const result = await actions.saveModel(props.editing?.id ?? null, {
        ...fields,
    });
    saving.value = false;

    if (!result.ok) {
        errors.value = result.errors ?? {};
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    emit('saved', {
        id: props.editing?.id ?? Date.now(),
        provider_id: props.editing?.provider_id ?? 1,
        model_id: fields.model_id.trim(),
        label: fields.label.trim() || fields.model_id.trim(),
        is_enabled: fields.is_enabled,
        user_description: fields.user_description.trim() || null,
        default_description:
            (props.editing ?? props.settingUp)?.default_description ?? null,
        max_concurrency: Number(fields.max_concurrency),
        rpm_limit: limit(fields.rpm_limit),
        tpm_limit: limit(fields.tpm_limit),
        rpd_limit: limit(fields.rpd_limit),
        first_token_timeout_s: Number(fields.first_token_timeout_s),
        languages: [
            ...(fields.en ? (['en'] as const) : []),
            ...(fields.my ? (['my'] as const) : []),
        ],
        max_output_tokens:
            props.editing?.max_output_tokens ??
            props.settingUp?.max_output_tokens ??
            0,
    });
}
</script>

<template>
    <EditPanel
        id="model-panel"
        :title="editing ? `Edit model · ${editing.model_id}` : 'Set up model'"
        save-label="Save model"
        :saving="saving"
        :can-delete="false"
        @close="emit('close')"
        @submit="submit"
    >
        <div class="flex flex-col gap-1.5">
            <Label for="model-id">Model id</Label>
            <Input
                id="model-id"
                v-model="fields.model_id"
                :readonly="editing === null"
                :aria-invalid="Boolean(errors.model_id)"
                aria-describedby="model-id-error"
            />
            <FieldError id="model-id-error" :message="errors.model_id" />
        </div>
        <div class="grid grid-cols-2 items-start gap-3">
            <div class="flex flex-col gap-1.5">
                <Label for="model-max_concurrency">Max concurrency</Label>
                <Input
                    id="model-max_concurrency"
                    v-model="fields.max_concurrency"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.max_concurrency)"
                    aria-describedby="model-max_concurrency-error"
                />
                <FieldError
                    id="model-max_concurrency-error"
                    :message="errors.max_concurrency"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="model-rpm_limit">RPM limit</Label>
                <Input
                    id="model-rpm_limit"
                    v-model="fields.rpm_limit"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.rpm_limit)"
                    aria-describedby="model-rpm_limit-error"
                />
                <FieldError
                    id="model-rpm_limit-error"
                    :message="errors.rpm_limit"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="model-tpm_limit">TPM limit</Label>
                <Input
                    id="model-tpm_limit"
                    v-model="fields.tpm_limit"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.tpm_limit)"
                    aria-describedby="model-tpm_limit-error"
                />
                <FieldError
                    id="model-tpm_limit-error"
                    :message="errors.tpm_limit"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="model-rpd_limit">RPD limit</Label>
                <Input
                    id="model-rpd_limit"
                    v-model="fields.rpd_limit"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.rpd_limit)"
                    aria-describedby="model-rpd_limit-error"
                />
                <FieldError
                    id="model-rpd_limit-error"
                    :message="errors.rpd_limit"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="model-first_token_timeout_s"
                    >First-token timeout (s)</Label
                >
                <Input
                    id="model-first_token_timeout_s"
                    v-model="fields.first_token_timeout_s"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.first_token_timeout_s)"
                    aria-describedby="model-first_token_timeout_s-error"
                />
                <FieldError
                    id="model-first_token_timeout_s-error"
                    :message="errors.first_token_timeout_s"
                />
            </div>
        </div>
        <p class="text-xs text-muted-foreground">
            RPM, TPM and RPD are this app's own scheduling limits. An active
            model needs all three.
        </p>
        <fieldset class="flex flex-col gap-1.5 text-[13px]">
            <legend class="mb-1.5 text-sm font-medium">Languages</legend>
            <label class="flex items-center gap-2">
                <input v-model="fields.en" type="checkbox" />English (en)
            </label>
            <label class="flex items-center gap-2">
                <input v-model="fields.my" type="checkbox" />Burmese (my)
            </label>
            <FieldError id="model-languages-error" :message="errors.en" />
        </fieldset>
        <p class="flex items-center gap-2 text-[13px] text-muted-foreground">
            <Lock class="size-3.5" aria-hidden="true" />
            Max output tokens:
            {{ (editing?.max_output_tokens ?? 8192).toLocaleString('en-US') }}
            (developer-configured)
        </p>
        <div class="flex items-center gap-2 text-[13px]">
            <ActiveSwitch v-model="fields.is_enabled" label="Active" />
            <span>Active: users can choose this model</span>
        </div>
        <div class="flex flex-col gap-1.5">
            <Label for="model-user_description">Description for users</Label>
            <Input
                id="model-user_description"
                v-model="fields.user_description"
                maxlength="150"
                :placeholder="
                    (editing ?? settingUp)?.default_description ?? undefined
                "
                :aria-invalid="Boolean(errors.user_description)"
                aria-describedby="model-user_description-hint model-user_description-error"
            />
            <p
                id="model-user_description-hint"
                class="text-xs text-muted-foreground"
            >
                Shown under the model id on the Generate page. Leave it blank to
                use the default text above.
            </p>
            <FieldError
                id="model-user_description-error"
                :message="errors.user_description"
            />
        </div>
    </EditPanel>
</template>
