<script setup lang="ts">
import { WandSparkles } from '@lucide/vue';
import { watch } from 'vue';
import FieldError from '@/components/FieldError.vue';
import LanguageToggle from '@/components/generate/LanguageToggle.vue';
import LengthPicker from '@/components/generate/LengthPicker.vue';
import ModelPicker from '@/components/generate/ModelPicker.vue';
import TonePicker from '@/components/generate/TonePicker.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { PageGeneration } from '@/composables/useGeneration';
import { useGenerationForm } from '@/composables/useGenerationForm';
import type { QuickGenerateOptions } from '@/types';

/**
 * Generate page workspace inputs (HLD U2, design p6, p15). The template comes
 * from the template browser; everything else is the shared generation form.
 * The page owns the generation engine and passes it in.
 */
const props = defineProps<{
    options: QuickGenerateOptions;
    templateId: number | null;
    available: number;
    generation: PageGeneration;
    /** Asked right before starting (unsaved edits in the output, G-28). */
    beforeStart?: () => Promise<boolean>;
}>();

const {
    form,
    language,
    lengthChoices,
    errors,
    isSending,
    blockReason,
    costLabel,
    counter,
    overLimit,
    clearError,
    submit,
} = useGenerationForm({
    options: () => props.options,
    available: () => props.available,
    generation: props.generation,
    initialTemplateId: props.templateId,
    beforeStart: () => props.beforeStart?.() ?? Promise.resolve(true),
});

/** Follow the template chosen in the browser. */
watch(
    () => props.templateId,
    (id) => {
        form.templateId = id;
        clearError('templateId');
    },
);
</script>

<template>
    <form
        class="flex flex-col gap-4 border-t border-border p-4 sm:p-5"
        novalidate
        @submit.prevent="submit"
    >
        <FieldError
            id="workspace-template-error"
            :message="errors.templateId"
        />

        <div class="flex flex-col gap-1.5">
            <div class="flex items-center justify-between">
                <Label for="workspace-prompt">Prompt / Topic</Label>
                <span
                    id="workspace-prompt-count"
                    class="text-xs tabular-nums"
                    :class="
                        overLimit ? 'text-danger' : 'text-subtle-foreground'
                    "
                >
                    {{ counter }}
                </span>
            </div>
            <textarea
                id="workspace-prompt"
                v-model="form.prompt"
                rows="4"
                placeholder="What should we write about? Add the details that matter: product, offer, audience, place."
                class="min-h-24 w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
                :aria-invalid="errors.prompt || overLimit ? 'true' : undefined"
                aria-describedby="workspace-prompt-count workspace-prompt-error"
                @input="clearError('prompt')"
            />
            <FieldError id="workspace-prompt-error" :message="errors.prompt" />
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="flex min-w-0 flex-col gap-1.5">
                <Label for="workspace-tone">Tone</Label>
                <TonePicker
                    id="workspace-tone"
                    v-model="form.tone"
                    :system-tones="options.systemTones"
                    :custom-tones="options.customTones"
                    :invalid="Boolean(errors.tone)"
                    described-by="workspace-tone-error"
                    @update:model-value="clearError('tone')"
                />
                <FieldError id="workspace-tone-error" :message="errors.tone" />
            </div>
            <ModelPicker
                id="workspace-model"
                v-model="form.modelId"
                :models="options.models"
                :language="language"
                :error="errors.modelId"
                @update:model-value="clearError('modelId')"
            />
        </div>

        <div
            class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between"
        >
            <LengthPicker
                id="workspace-length"
                v-model="form.outputLength"
                class="md:flex-1"
                :choices="lengthChoices"
                :error="errors.outputLength"
                @update:model-value="clearError('outputLength')"
            />
            <div class="flex flex-col gap-1.5">
                <span class="text-sm font-medium">Output language</span>
                <LanguageToggle v-model="language" />
            </div>
            <Button
                type="submit"
                class="w-full md:w-auto"
                :disabled="blockReason !== null || isSending"
                :aria-describedby="
                    blockReason ? 'workspace-block-reason' : undefined
                "
            >
                <Spinner v-if="isSending" class="size-4" />
                <WandSparkles v-else class="size-4" />
                {{ costLabel }}
            </Button>
        </div>

        <p
            v-if="blockReason"
            id="workspace-block-reason"
            class="text-[13px] text-muted-foreground md:text-right"
        >
            {{ blockReason }}
        </p>
    </form>
</template>
