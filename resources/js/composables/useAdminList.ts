import type { Ref } from 'vue';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import type { CatalogKind } from '@/composables/actions/adminCatalog';
import { useAdminCatalogActions } from '@/composables/actions/adminCatalog';
import { moveItem, renumber } from '@/lib/adminCatalog';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';

type Item = { id: number; sort_order: number; is_active: boolean };

/**
 * Local copy of an admin list: activate, reorder and delete apply at once and
 * are undone if the server refuses. New props replace the copy.
 */
export function useAdminList<T extends Item>(
    kind: CatalogKind,
    source: () => T[],
) {
    const actions = useAdminCatalogActions();
    const items = ref(source()) as Ref<T[]>;
    const deleting = ref(false);

    watch(source, (value) => (items.value = value));

    function fail(message: string, previous: T[]): void {
        items.value = previous;
        toast.error(message, { duration: ERROR_TOAST_DURATION_MS });
    }

    async function setActive(id: number, active: boolean): Promise<void> {
        const previous = items.value;
        items.value = previous.map((item) =>
            item.id === id ? { ...item, is_active: active } : item,
        );
        const result = await actions.setActive(kind, id, active);

        if (result.ok) {
            toast.success(result.message);
        } else {
            fail(result.message, previous);
        }
    }

    async function move(from: number, to: number): Promise<void> {
        const previous = items.value;
        const moved = moveItem(previous, from, to);

        if (moved === previous) {
            return;
        }

        items.value = renumber(moved);
        const result = await actions.reorder(
            kind,
            items.value.map((item) => item.id),
        );

        if (result.ok) {
            toast.success(result.message);
        } else {
            fail(result.message, previous);
        }
    }

    async function remove(id: number): Promise<boolean> {
        deleting.value = true;
        const result = await actions.remove(kind, id);
        deleting.value = false;

        if (!result.ok) {
            fail(result.message, items.value);

            return false;
        }

        items.value = items.value.filter((item) => item.id !== id);
        toast.success(result.message);

        return true;
    }

    return { items, deleting, setActive, move, remove };
}
