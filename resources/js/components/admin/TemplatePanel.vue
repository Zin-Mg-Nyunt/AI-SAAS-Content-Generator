<script setup lang="ts">
import { AlertCircle, Search } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import EditPanel from '@/components/admin/EditPanel.vue';
import FieldError from '@/components/FieldError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useAdminCatalogActions } from '@/composables/actions/adminCatalog';
import type { FieldErrors, TemplateFields } from '@/lib/adminCatalog';
import { validateTemplate } from '@/lib/adminCatalog';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { templateIcons } from '@/lib/templateIcons';
import type { AdminTemplate, CategoryRow } from '@/types';

/**
 * Create or edit a template (HLD B5.1) in a wide side panel (D-035). The
 * system prompt is sent to admins only.
 */
const props = defineProps<{
    editing: AdminTemplate | null;
    templates: AdminTemplate[];
    categories: CategoryRow[];
    limits: { descriptionMax: number; promptMax: number };
}>();

const emit = defineEmits<{
    close: [];
    saved: [row: AdminTemplate];
    remove: [row: AdminTemplate];
    dirty: [value: boolean];
}>();

const actions = useAdminCatalogActions();
const fields = reactive<TemplateFields>({
    name: props.editing?.name ?? '',
    category_id: props.editing?.category_id ?? null,
    description: props.editing?.description ?? '',
    icon: props.editing?.icon ?? 'FileText',
    system_prompt: props.editing?.system_prompt ?? '',
    is_active: props.editing?.is_active ?? true,
    sort_order: String(
        props.editing?.sort_order ??
            Math.max(0, ...props.templates.map((t) => t.sort_order)) + 1,
    ),
});
const errors = ref<FieldErrors<TemplateFields>>({});
const failure = ref<string | null>(null);
const saving = ref(false);

const initial = JSON.stringify(fields);
watch(fields, () => emit('dirty', JSON.stringify(fields) !== initial));

const categoryValue = computed({
    get: () => (fields.category_id === null ? '' : String(fields.category_id)),
    set: (value) => (fields.category_id = value ? Number(value) : null),
});

const iconSearch = ref('');
const icons = computed(() =>
    Object.entries(templateIcons).filter(([name]) =>
        name.toLowerCase().includes(iconSearch.value.trim().toLowerCase()),
    ),
);

async function submit(): Promise<void> {
    const current = props.editing;
    const categoryName =
        props.categories.find((c) => c.id === fields.category_id)?.name ?? '';
    failure.value = null;
    errors.value = validateTemplate(fields, {
        takenNames: props.templates.filter((t) => t.id !== current?.id),
        categoryName,
        ...props.limits,
    });

    if (Object.keys(errors.value).length > 0 || fields.category_id === null) {
        return;
    }

    saving.value = true;
    const result = await actions.saveTemplate(current?.id ?? null, {
        ...fields,
    });
    saving.value = false;

    if (!result.ok) {
        errors.value = result.errors ?? {};
        failure.value = result.message;
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    const name = fields.name.trim();
    emit('saved', {
        id: current?.id ?? Date.now(),
        slug: current?.slug ?? name.toLowerCase().replace(/\s+/g, '-'),
        name,
        description: fields.description.trim(),
        icon: fields.icon,
        category_id: fields.category_id,
        category_name: categoryName,
        system_prompt: fields.system_prompt,
        is_active: fields.is_active,
        sort_order: Number(fields.sort_order),
        updated_at: new Date().toISOString(),
        updated_by: 'You',
        used_30d: current?.used_30d ?? 0,
    });
}

const textarea =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive';
</script>

<template>
    <EditPanel
        id="template-panel"
        :title="editing ? `Edit template · ${editing.name}` : 'New template'"
        save-label="Save template"
        :saving="saving"
        :can-delete="editing !== null"
        @close="emit('close')"
        @submit="submit"
        @remove="editing && emit('remove', editing)"
    >
        <p class="text-xs text-muted-foreground">
            The system prompt is never sent to users' browsers. Every save is
            audited with a before/after diff.
        </p>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-1">
            <div class="flex flex-col gap-1.5">
                <Label for="template-name">Name</Label>
                <Input
                    id="template-name"
                    v-model="fields.name"
                    :aria-invalid="Boolean(errors.name)"
                    aria-describedby="template-name-error"
                />
                <p class="text-xs text-muted-foreground">
                    Unique within its category.
                </p>
                <FieldError id="template-name-error" :message="errors.name" />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="template-category">Category</Label>
                <Select v-model="categoryValue">
                    <SelectTrigger
                        id="template-category"
                        class="w-full"
                        :aria-invalid="Boolean(errors.category_id)"
                        aria-describedby="template-category-error"
                    >
                        <SelectValue placeholder="Choose a category" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="category in categories"
                            :key="category.id"
                            :value="String(category.id)"
                            >{{ category.name }}</SelectItem
                        >
                    </SelectContent>
                </Select>
                <FieldError
                    id="template-category-error"
                    :message="errors.category_id"
                />
            </div>
        </div>

        <div class="flex flex-col gap-1.5">
            <div class="flex justify-between gap-2">
                <Label for="template-description">Description</Label>
                <span class="text-xs text-muted-foreground tabular-nums">
                    {{ fields.description.length }} /
                    {{ limits.descriptionMax }}
                </span>
            </div>
            <Input
                id="template-description"
                v-model="fields.description"
                :aria-invalid="Boolean(errors.description)"
                aria-describedby="template-description-error"
            />
            <p class="text-xs text-muted-foreground">
                Shown on template cards.
            </p>
            <FieldError
                id="template-description-error"
                :message="errors.description"
            />
        </div>

        <fieldset class="flex flex-col gap-2">
            <legend class="mb-1.5 text-sm font-medium">Icon</legend>
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="iconSearch"
                    type="search"
                    class="pl-9"
                    placeholder="Search icons"
                    aria-label="Search icons"
                />
            </div>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="[name, icon] in icons"
                    :key="name"
                    type="button"
                    class="flex size-9 items-center justify-center rounded-md border focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        fields.icon === name
                            ? 'border-primary bg-accent text-accent-foreground'
                            : 'border-border hover:bg-accent/50'
                    "
                    :aria-pressed="fields.icon === name"
                    :aria-label="name"
                    :title="name"
                    @click="fields.icon = name"
                >
                    <component :is="icon" class="size-4" />
                </button>
                <p
                    v-if="icons.length === 0"
                    class="text-[13px] text-muted-foreground"
                >
                    No icon matches.
                </p>
            </div>
        </fieldset>

        <div class="flex flex-col gap-1.5">
            <div class="flex justify-between gap-2">
                <Label for="template-prompt"
                    >System prompt / instructions</Label
                >
                <span class="text-xs text-muted-foreground tabular-nums">
                    {{ fields.system_prompt.length.toLocaleString('en-US') }} /
                    {{ limits.promptMax.toLocaleString('en-US') }}
                </span>
            </div>
            <textarea
                id="template-prompt"
                v-model="fields.system_prompt"
                rows="12"
                :class="textarea"
                :aria-invalid="Boolean(errors.system_prompt)"
                aria-describedby="template-prompt-error"
            />
            <p class="text-xs text-muted-foreground">
                Tone, language and the user's topic are added automatically. Max
                output length is developer-configured, not set here.
            </p>
            <FieldError
                id="template-prompt-error"
                :message="errors.system_prompt"
            />
        </div>

        <div class="flex flex-wrap items-end gap-6">
            <div class="flex h-9 items-center gap-2 text-[13px]">
                <ActiveSwitch v-model="fields.is_active" label="Active" />
                <span>Active</span>
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="template-order">Sort order</Label>
                <Input
                    id="template-order"
                    v-model="fields.sort_order"
                    class="w-28"
                    inputmode="numeric"
                    :aria-invalid="Boolean(errors.sort_order)"
                    aria-describedby="template-order-error"
                />
                <FieldError
                    id="template-order-error"
                    :message="errors.sort_order"
                />
            </div>
        </div>

        <p
            v-if="failure"
            role="alert"
            class="flex gap-2 rounded-md bg-danger-soft p-3 text-[13px] text-danger"
        >
            <AlertCircle class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            {{ failure }}
        </p>
    </EditPanel>
</template>
