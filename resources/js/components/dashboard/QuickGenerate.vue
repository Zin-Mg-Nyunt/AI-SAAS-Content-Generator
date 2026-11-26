<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ArrowRight, WandSparkles, Zap } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
import LanguageToggle from '@/components/generate/LanguageToggle.vue';
import TemplatePicker from '@/components/generate/TemplatePicker.vue';
import TonePicker from '@/components/generate/TonePicker.vue';
import NavButton from '@/components/NavButton.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useGenerationActions } from '@/composables/actions/generation';
import type { FieldErrors } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { QuickGenerateFields } from '@/lib/quickGenerate';
import {
    characterCount,
    generateBlockReason,
    parseToneValue,
    toneValue,
    validateQuickGenerate,
} from '@/lib/quickGenerate';
import type {
    ActiveGeneration,
    DashboardStats,
    OutputLanguage,
    QuickGenerateOptions,
} from '@/types';

/**
 * Quick Generate (HLD U1, row 2 left). A3.3 builds the form, its rules and the
 * disabled reasons; A5 adds streaming the result into a card below the form,
 * sharing one generation engine with the Generate page.
 */
const props = defineProps<{
    options: QuickGenerateOptions;
    stats: DashboardStats;
    activeGeneration: ActiveGeneration | null;
}>();

const page = usePage();
const generation = useGenerationActions();

const form = reactive<QuickGenerateFields>({
    templateId: props.options.templates[0]?.id ?? null,
    tone: props.options.systemTones[0]
        ? toneValue('system', props.options.systemTones[0].id)
        : null,
    prompt: '',
});
const language = ref<OutputLanguage>('en');
const errors = ref<FieldErrors<QuickGenerateFields>>({});
const isSending = ref(false);

const blockReason = computed(() => {
    const user = page.props.auth.user;

    return generateBlockReason({
        maintenance: page.props.maintenance?.enabled ?? false,
        isAdmin: user?.role === 'admin',
        verified: Boolean(user?.email_verified_at),
        running: props.activeGeneration !== null,
        available: props.stats.available_credits,
        cost: props.options.generationCost,
    });
});

const costLabel = computed(() => {
    const cost = props.options.generationCost;

    return `Generate · ${cost} ${cost === 1 ? 'credit' : 'credits'}`;
});

const counter = computed(() =>
    characterCount(form.prompt.length, props.options.promptMaxLength),
);
const overLimit = computed(
    () => form.prompt.length > props.options.promptMaxLength,
);

function clearError(field: keyof QuickGenerateFields): void {
    if (errors.value[field]) {
        errors.value = { ...errors.value, [field]: undefined };
    }
}

async function submit(): Promise<void> {
    if (blockReason.value !== null || isSending.value) {
        return;
    }

    errors.value = validateQuickGenerate(form, props.options.promptMaxLength);
    const tone = form.tone ? parseToneValue(form.tone) : null;

    if (
        Object.values(errors.value).some(Boolean) ||
        !tone ||
        form.templateId === null
    ) {
        return;
    }

    isSending.value = true;

    const result = await generation.start({
        template_id: form.templateId,
        prompt: form.prompt.trim(),
        tone_type: tone.type,
        tone_id: tone.id,
        language: language.value,
        client_request_id: crypto.randomUUID(),
    });

    isSending.value = false;

    if (result.ok) {
        toast.success(result.message);

        return;
    }

    toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
}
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
    </section>
</template>
