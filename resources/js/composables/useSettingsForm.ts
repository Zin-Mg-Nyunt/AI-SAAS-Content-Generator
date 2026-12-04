import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import type { ActionResult } from '@/composables/actions/types';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';

/**
 * One Settings tab's form: validate, save, discard, and report unsaved edits
 * to the page so leaving the tab asks first (G-28).
 */
export function useSettingsForm<T extends object>(options: {
    initial: T;
    validate: (fields: T) => Partial<Record<string, string>>;
    save: (fields: T) => Promise<ActionResult>;
    onDirty: (dirty: boolean) => void;
    /** Values reset after a successful save, e.g. a typed secret. */
    clear?: Partial<T>;
    /** Runs after a successful save with what was sent. */
    saved?: (sent: T) => void;
}) {
    const copy = (value: T): T => JSON.parse(JSON.stringify(value)) as T;
    const fields = reactive(copy(options.initial)) as T;
    const baseline = ref(JSON.stringify(fields));
    const errors = ref<Partial<Record<string, string>>>({});
    const saving = ref(false);
    const dirty = computed(() => JSON.stringify(fields) !== baseline.value);

    watch(dirty, (value) => options.onDirty(value), { flush: 'sync' });

    async function submit(): Promise<boolean> {
        errors.value = options.validate(fields);

        if (Object.keys(errors.value).length > 0 || saving.value) {
            return false;
        }

        saving.value = true;
        const sent = copy(fields);
        const result = await options.save(copy(sent));
        saving.value = false;

        if (!result.ok) {
            errors.value = result.errors ?? {};
            toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

            return false;
        }

        toast.success(result.message);
        options.saved?.(sent);
        Object.assign(fields, options.clear);
        // Only what was sent counts as saved; later edits stay unsaved.
        baseline.value = JSON.stringify({ ...sent, ...options.clear });

        return true;
    }

    function discard(): void {
        Object.assign(fields, JSON.parse(baseline.value));
        errors.value = {};
    }

    return { fields, errors, saving, dirty, submit, discard };
}
