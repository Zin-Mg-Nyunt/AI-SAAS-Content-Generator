<script setup lang="ts">
import { ArrowRight, WandSparkles, Zap } from '@lucide/vue';
import { computed } from 'vue';
import FieldError from '@/components/FieldError.vue';
import GenerationPanel from '@/components/generate/GenerationPanel.vue';
import LanguageToggle from '@/components/generate/LanguageToggle.vue';
import LengthPicker from '@/components/generate/LengthPicker.vue';
import ModelPicker from '@/components/generate/ModelPicker.vue';
import TemplatePicker from '@/components/generate/TemplatePicker.vue';
import TonePicker from '@/components/generate/TonePicker.vue';
import NavButton from '@/components/NavButton.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useGeneration } from '@/composables/useGeneration';
import { useGenerationForm } from '@/composables/useGenerationForm';
import type {
    ContentDetail,
    DashboardStats,
    GenerationStatus,
    OutputOwner,
    QuickGenerateOptions,
} from '@/types';

/**
 * Quick Generate (HLD U1, row 2 left). A3.3 builds the form, its rules and the
 * disabled reasons. A5.3: the shared generation engine (same rules as the
 * Generate page, one per-user limit, D-028) resumes the dashboard's Output Box
 * owner. A5.5: the output is the shared `GenerationPanel` (quick variant)
 * below the form; nothing shows while idle. A final status tells the page
 * (`finished`) so it refreshes the stats and Recent Content.
 */
const props = defineProps<{
    options: QuickGenerateOptions;
    stats: DashboardStats;
    outputOwner: OutputOwner | null;
    ownerContent: ContentDetail | null;
}>();

const emit = defineEmits<{
    finished: [status: GenerationStatus];
}>();

/**
 * Stopped when the dashboard unmounts (the tracker then follows a running
 * generation in the background); Incomplete, Failed and Cancelled text is
 * cleared when leaving the Dashboard (HLD U2).
 */
const generation = useGeneration({
    owner: () => props.outputOwner,
    hooks: { onFinished: (status) => emit('finished', status) },
});

const ownerContent = computed(() =>
    props.outputOwner?.status === 'completed' ? props.ownerContent : null,
);

/** Form logic shared with the Generate page (`useGenerationForm`). */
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
    available: () => props.stats.available_credits,
    generation,
    initialTemplateId: props.options.templates[0]?.id ?? null,
});
</script>

<template>
    <section
        aria-labelledby="quick-generate-title"
        class="flex min-w-0 flex-col rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex items-center justify-between gap-3 border-b border-border px-5 py-3"
        >
            <h2
                id="quick-generate-title"
                class="flex shrink-0 items-center gap-2 text-[15px] font-semibold whitespace-nowrap"
            >
                <Zap class="size-4" aria-hidden="true" />
                Quick Generate
            </h2>
            <NavButton
                href="/generate"
                variant="link"
                size="sm"
                class="min-w-0 shrink px-0 text-[13px]"
                aria-label="Open full workspace"
            >
                <span class="truncate sm:hidden">Full workspace</span>
                <span class="hidden truncate sm:inline"
                    >Open full workspace</span
                >
                <ArrowRight class="size-3.5" aria-hidden="true" />
            </NavButton>
        </div>

        <form
            class="flex flex-col gap-4 p-5"
            novalidate
            @submit.prevent="submit"
        >
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <Label for="quick-template">Template</Label>
                    <TemplatePicker
                        id="quick-template"
                        v-model="form.templateId"
                        :templates="options.templates"
                        :invalid="Boolean(errors.templateId)"
                        described-by="quick-template-error"
                        @update:model-value="clearError('templateId')"
                    />
                    <FieldError
                        id="quick-template-error"
                        :message="errors.templateId"
                    />
                </div>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <Label for="quick-tone">Tone</Label>
                    <TonePicker
                        id="quick-tone"
                        v-model="form.tone"
                        :system-tones="options.systemTones"
                        :custom-tones="options.customTones"
                        :invalid="Boolean(errors.tone)"
                        described-by="quick-tone-error"
                        @update:model-value="clearError('tone')"
                    />
                    <FieldError id="quick-tone-error" :message="errors.tone" />
                </div>
                <ModelPicker
                    id="quick-model"
                    v-model="form.modelId"
                    class="sm:col-span-2"
                    :models="options.models"
                    :language="language"
                    :error="errors.modelId"
                    @update:model-value="clearError('modelId')"
                />
                <LengthPicker
                    id="quick-length"
                    v-model="form.outputLength"
                    class="sm:col-span-2"
                    :choices="lengthChoices"
                    :error="errors.outputLength"
                    @update:model-value="clearError('outputLength')"
                />
            </div>

            <div class="flex flex-col gap-1.5">
                <div class="flex items-center justify-between">
                    <Label for="quick-prompt">Prompt / Topic</Label>
                    <span
                        id="quick-prompt-count"
                        class="text-xs tabular-nums"
                        :class="
                            overLimit ? 'text-danger' : 'text-subtle-foreground'
                        "
                    >
                        {{ counter }}
                    </span>
                </div>
                <textarea
                    id="quick-prompt"
                    v-model="form.prompt"
                    rows="3"
                    placeholder="What should we write about? e.g. Weekend brunch special at Shwe Café"
                    class="min-h-20 w-full resize-y rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
                    :aria-invalid="
                        errors.prompt || overLimit ? 'true' : undefined
                    "
                    aria-describedby="quick-prompt-count quick-prompt-error"
                    @input="clearError('prompt')"
                />
                <FieldError id="quick-prompt-error" :message="errors.prompt" />
            </div>

            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <LanguageToggle v-model="language" />
                <div
                    class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:gap-3"
                >
                    <p
                        v-if="blockReason"
                        id="quick-generate-reason"
                        class="text-[13px] text-muted-foreground sm:text-right"
                    >
                        {{ blockReason }}
                    </p>
                    <Button
                        type="submit"
                        class="w-full sm:w-auto"
                        :disabled="blockReason !== null || isSending"
                        :aria-describedby="
                            blockReason ? 'quick-generate-reason' : undefined
                        "
                    >
                        <Spinner v-if="isSending" class="size-4" />
                        <WandSparkles v-else class="size-4" />
                        {{ costLabel }}
                    </Button>
                </div>
            </div>
        </form>

        <!-- Output Box (HLD U1): the shared panel; nothing shows while idle. -->
        <GenerationPanel
            v-if="generation.state.value.phase !== 'idle' || ownerContent"
            variant="quick"
            :generation="generation"
            :owner-content="ownerContent"
        />
    </section>
</template>
