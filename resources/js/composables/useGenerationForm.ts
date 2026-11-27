import { usePage } from '@inertiajs/vue3';
import type { ComputedRef, Ref } from 'vue';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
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
import type { OutputLanguage, QuickGenerateOptions } from '@/types';

export type GenerationFormSource = {
    options: () => QuickGenerateOptions;
    /** Available credits from the server (balance minus reserved). */
    available: () => number;
    /** A generation is queued or running (one at a time). */
    running: () => boolean;
    initialTemplateId: number | null;
};

/**
 * The generation form shared by Quick Generate (HLD U1) and the Generate page
 * (U2): fields, counter, why Generate is blocked, validation and the request.
 * Submitting goes through the generation actions (D-014); the A5.3 engine
 * takes over what happens after the request.
 */
export function useGenerationForm(source: GenerationFormSource): {
    form: QuickGenerateFields;
    language: Ref<OutputLanguage>;
    errors: Ref<FieldErrors<QuickGenerateFields>>;
    isSending: Ref<boolean>;
    blockReason: ComputedRef<string | null>;
    costLabel: ComputedRef<string>;
    counter: ComputedRef<string>;
    overLimit: ComputedRef<boolean>;
    clearError: (field: keyof QuickGenerateFields) => void;
    submit: () => Promise<void>;
} {
    const page = usePage();
    const generation = useGenerationActions();
    const firstSystemTone = source.options().systemTones[0];

    const form = reactive<QuickGenerateFields>({
        templateId: source.initialTemplateId,
        tone: firstSystemTone ? toneValue('system', firstSystemTone.id) : null,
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
            running: source.running(),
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

        errors.value = validateQuickGenerate(
            form,
            source.options().promptMaxLength,
        );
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

    return {
        form,
        language,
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
