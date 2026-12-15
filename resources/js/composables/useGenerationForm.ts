import { router, usePage } from '@inertiajs/vue3';
import type { ComputedRef, Ref } from 'vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import type { PageGeneration } from '@/composables/useGeneration';
import type { FieldErrors } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { QuickGenerateFields } from '@/lib/quickGenerate';
import {
    characterCount,
    generateBlockReason,
    generationRequestErrors,
    lengthFor,
    modelError,
    parseToneValue,
    toneValue,
    validateQuickGenerate,
} from '@/lib/quickGenerate';
import type {
    LengthChoice,
    OutputLanguage,
    QuickGenerateOptions,
} from '@/types';

export type GenerationFormSource = {
    options: () => QuickGenerateOptions;
    /** Available credits from the server (balance minus reserved). */
    available: () => number;
    /**
     * The page's generation engine (`useGeneration`). The page owns it because
     * it also renders the output and resumes the Output Box owner; the form
     * only starts through it and reads whether one is running (one per user,
     * D-028).
     */
    generation: PageGeneration;
    initialTemplateId: number | null;
    /**
     * Asked after validation, right before starting: false keeps the current
     * output (the Generate page asks first when the completed output has
     * unsaved edits, G-28).
     */
    beforeStart?: () => Promise<boolean>;
};

/**
 * The generation form shared by Quick Generate (HLD U1) and the Generate page
 * (U2): fields, counter, why Generate is blocked, validation and the request.
 * Submitting starts the page's generation engine; failures to start are
 * toasted, everything after the start shows in the output.
 */
export function useGenerationForm(source: GenerationFormSource): {
    form: QuickGenerateFields;
    language: Ref<OutputLanguage>;
    /** The lengths the chosen template offers; empty until one is chosen (D-071). */
    lengthChoices: ComputedRef<LengthChoice[]>;
    errors: Ref<FieldErrors<QuickGenerateFields>>;
    isSending: ComputedRef<boolean>;
    blockReason: ComputedRef<string | null>;
    costLabel: ComputedRef<string>;
    counter: ComputedRef<string>;
    overLimit: ComputedRef<boolean>;
    clearError: (field: keyof QuickGenerateFields) => void;
    submit: () => Promise<void>;
} {
    const page = usePage();
    const generation = source.generation;
    const firstSystemTone = source.options().systemTones[0];

    const form = reactive<QuickGenerateFields>({
        templateId: source.initialTemplateId,
        tone: firstSystemTone ? toneValue('system', firstSystemTone.id) : null,
        // Nothing is preselected: the user always chooses (D-070).
        modelId: null,
        outputLength: 'medium',
        prompt: '',
    });
    const language = ref<OutputLanguage>('en');
    const lengthChoices = computed(
        () =>
            source
                .options()
                .templates.find((template) => template.id === form.templateId)
                ?.lengths ?? [],
    );
    const errors = ref<FieldErrors<QuickGenerateFields>>({});
    watch(lengthChoices, (choices) => {
        form.outputLength = lengthFor(form.outputLength, choices);
        clearError('outputLength');
    });
    /** Shown at once when the language changes, not only after Generate. */
    watch(language, () => {
        if (form.modelId === null) {
            return;
        }

        errors.value = {
            ...errors.value,
            modelId: modelError(
                form.modelId,
                source.options().models,
                language.value,
            ),
        };
    });
    /** The POST is on its way: Generate is already disabled (D-028), with a spinner. */
    const isSending = computed(
        () => generation.state.value.phase === 'starting',
    );

    const blockReason = computed(() => {
        const user = page.props.auth.user;

        return generateBlockReason({
            maintenance: page.props.maintenance?.enabled ?? false,
            // The server's role is `superadmin`; `admin` is the preview persona.
            isAdmin: user?.role === 'superadmin' || user?.role === 'admin',
            verified: Boolean(user?.email_verified_at),
            // Disabled from the click until a final server status (D-028);
            // while the POST is on its way the spinner says enough.
            running: generation.isRunning.value && !isSending.value,
            available: source.available(),
            cost: source.options().generationCost,
        });
    });

    const costLabel = computed(() => {
        const cost = source.options().generationCost;

        return `Generate · ${cost} ${cost === 1 ? 'credit' : 'credits'}`;
    });

    const counter = computed(() =>
        characterCount(form.prompt.length, source.options().promptMaxLength),
    );
    const overLimit = computed(
        () => form.prompt.length > source.options().promptMaxLength,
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

        const models = source.options().models;
        errors.value = {
            ...validateQuickGenerate(form, source.options().promptMaxLength),
            modelId: modelError(form.modelId, models, language.value),
        };
        const tone = form.tone ? parseToneValue(form.tone) : null;

        if (
            Object.values(errors.value).some(Boolean) ||
            !tone ||
            form.templateId === null ||
            form.modelId === null
        ) {
            return;
        }

        if (source.beforeStart && !(await source.beforeStart())) {
            return;
        }

        const result = await generation.start({
            template_id: form.templateId,
            prompt: form.prompt.trim(),
            tone_type: tone.type,
            tone_id: tone.id,
            language: language.value,
            model_id: form.modelId,
            output_length: form.outputLength,
            client_request_id: crypto.randomUUID(),
        });

        if (result.ok) {
            return;
        }

        // 409 generation_active: the existing generation was adopted into the
        // Output Box; an error toast with the block reason (HLD A6 U2 table).
        if (!result.adopted) {
            errors.value = generationRequestErrors(result.errors);

            if (result.errors?.model_id) {
                // The list on the page is out of date: show what can be used now.
                router.reload({ only: ['options', 'quickGenerate'] });
            }
        }

        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }

    return {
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
    };
}
