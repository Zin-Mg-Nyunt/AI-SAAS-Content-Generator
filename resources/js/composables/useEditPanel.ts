import type { Ref } from 'vue';
import { ref, shallowRef } from 'vue';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';

/**
 * Which record the side panel edits (`row` null creates; closed when the
 * target is null). Unsaved edits are asked about before they are dropped:
 * closing, switching records or leaving the page (G-28).
 */
export function useEditPanel<T extends { id: number }>() {
    const target = shallowRef<{ row: T | null } | null>(null);
    const dirty = ref(false) as Ref<boolean>;
    const unsaved = useUnsavedChanges(dirty);

    async function set(next: { row: T | null } | null): Promise<void> {
        if (!(await unsaved.confirm('edit'))) {
            return;
        }

        dirty.value = false;
        target.value = next;
    }

    return {
        target,
        dirty,
        unsaved,
        open: (row: T | null) => set({ row }),
        close: () => set(null),
        /** After a save or delete there is nothing left to keep. */
        finish(): void {
            dirty.value = false;
            target.value = null;
        },
    };
}
