import { toast } from 'vue-sonner';
import type { PageGeneration } from '@/composables/useGeneration';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';

/**
 * Cancel actions for an Output Box (HLD A6 U2, D-028 final). The first cancel
 * is always sent without `accept_charge`; the engine opens the confirmation
 * dialog only when the server answers 409 `output_started`. Errors other than
 * that answer are toasted. The page never decides the credit outcome.
 */
export function useGenerationCancel(
    generation: Pick<
        PageGeneration,
        'cancel' | 'confirmCancel' | 'keepGenerating'
    >,
): {
    cancel: () => Promise<void>;
    confirmCancel: () => Promise<void>;
    onDialogOpen: (open: boolean) => void;
} {
    async function cancel(): Promise<void> {
        const result = await generation.cancel();

        if (!result.ok && !result.confirm) {
            toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
        }
    }

    async function confirmCancel(): Promise<void> {
        const result = await generation.confirmCancel();

        if (!result.ok && !result.confirm) {
            toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
        }
    }

    /** Closing the dialog any other way (Escape, outside click) keeps generating. */
    function onDialogOpen(open: boolean): void {
        if (!open) {
            generation.keepGenerating();
        }
    }

    return { cancel, confirmCancel, onDialogOpen };
}
