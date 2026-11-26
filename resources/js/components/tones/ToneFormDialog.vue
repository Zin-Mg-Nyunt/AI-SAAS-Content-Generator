<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FieldError from '@/components/FieldError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { ToneFields } from '@/lib/tones';
import { characterLength, fieldCounter, validateTone } from '@/lib/tones';
import type { CustomTone, ToneLimits } from '@/types';

/**
 * Create or edit a custom tone (HLD U4, design p25–p26). Open with `tone` = null
 * to create. The parent runs the action and closes the dialog on success.
 */
const props = defineProps<{
    open: boolean;
    tone: CustomTone | null;
    limits: ToneLimits;
    saving: boolean;
    /** Field errors from the server (Stage D). */
    serverErrors?: Partial<Record<keyof ToneFields, string>>;
}>();

const emit = defineEmits<{
    'update:open': [open: boolean];
    submit: [fields: ToneFields];
}>();

const fields = reactive<ToneFields>({
    name: '',
    sample_content: '',
    description: '',
});
const errors = ref<Partial<Record<keyof ToneFields, string>>>({});

const isEdit = computed(() => props.tone !== null);

/** Reset the form each time the dialog opens. */
watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        fields.name = props.tone?.name ?? '';
        fields.sample_content = props.tone?.sample_content ?? '';
        fields.description = props.tone?.description ?? '';
        errors.value = {};
    },
    { immediate: true },
);

watch(
    () => props.serverErrors,
    (value) => {
        if (value) {
            errors.value = { ...errors.value, ...value };
        }
    },
);

function over(field: keyof ToneFields, max: number): boolean {
    return characterLength(fields[field]) > max;
}

function clearError(field: keyof ToneFields): void {
    if (errors.value[field]) {
        errors.value = { ...errors.value, [field]: undefined };
    }
}

function submit(): void {
    errors.value = validateTone(fields, props.limits);

    if (Object.values(errors.value).some(Boolean)) {
        return;
    }

    emit('submit', {
        name: fields.name.trim(),
        sample_content: fields.sample_content.trim(),
        description: fields.description.trim(),
    });
}

const textareaClass =
    'w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:bg-input/30 dark:aria-invalid:ring-destructive/40';
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(value: boolean) => emit('update:open', value)"
    >
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{
                    isEdit ? 'Edit tone' : 'Create tone'
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        isEdit
                            ? 'Changes apply to future generations only.'
                            : 'Paste writing that sounds like you. We match the style, not the content.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <form
                id="tone-form"
                class="flex flex-col gap-4"
                novalidate
                @submit.prevent="submit"
            >
                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between">
                        <Label for="tone-name">Name</Label>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                errors.name || over('name', limits.nameMax)
                                    ? 'text-danger'
                                    : 'text-subtle-foreground'
                            "
                        >
                            {{ fieldCounter(fields.name, limits.nameMax) }}
                        </span>
                    </div>
                    <Input
                        id="tone-name"
                        v-model="fields.name"
                        placeholder="e.g. Shwe Café brand voice"
                        :aria-invalid="errors.name ? 'true' : undefined"
                        aria-describedby="tone-name-error"
                        @input="clearError('name')"
                    />
                    <FieldError id="tone-name-error" :message="errors.name" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between">
                        <Label for="tone-sample">Sample content</Label>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                errors.sample_content ||
                                over('sample_content', limits.sampleMax)
                                    ? 'text-danger'
                                    : 'text-subtle-foreground'
                            "
                        >
                            {{
                                fieldCounter(
                                    fields.sample_content,
                                    limits.sampleMax,
                                )
                            }}
                        </span>
                    </div>
                    <textarea
                        id="tone-sample"
                        v-model="fields.sample_content"
                        rows="5"
                        placeholder="Paste a post, an email or a product description you wrote."
                        :class="[textareaClass, 'min-h-28']"
                        :aria-invalid="
                            errors.sample_content ? 'true' : undefined
                        "
                        aria-describedby="tone-sample-error"
                        @input="clearError('sample_content')"
                    />
                    <FieldError
                        id="tone-sample-error"
                        :message="errors.sample_content"
                    />
                </div>

                <div class="flex flex-col gap-1.5">
                    <div class="flex items-center justify-between">
                        <Label for="tone-description">
                            Description
                            <span class="font-normal text-muted-foreground"
                                >(optional)</span
                            >
                        </Label>
                        <span
                            class="text-xs tabular-nums"
                            :class="
                                errors.description ||
                                over('description', limits.descriptionMax)
                                    ? 'text-danger'
                                    : 'text-subtle-foreground'
                            "
                        >
                            {{
                                fieldCounter(
                                    fields.description,
                                    limits.descriptionMax,
                                )
                            }}
                        </span>
                    </div>
                    <Input
                        id="tone-description"
                        v-model="fields.description"
                        placeholder="When to use this tone"
                        :aria-invalid="errors.description ? 'true' : undefined"
                        aria-describedby="tone-description-error"
                        @input="clearError('description')"
                    />
                    <FieldError
                        id="tone-description-error"
                        :message="errors.description"
                    />
                </div>
            </form>

            <DialogFooter>
                <Button
                    variant="outline"
                    :disabled="saving"
                    @click="emit('update:open', false)"
                >
                    Cancel
                </Button>
                <Button type="submit" form="tone-form" :disabled="saving">
                    <Spinner v-if="saving" class="size-4" />
                    {{ isEdit ? 'Save changes' : 'Create tone' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
