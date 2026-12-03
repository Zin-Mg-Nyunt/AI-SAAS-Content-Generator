import { ref } from 'vue';

/** Native drag and drop between the rows of one list. */
export function useRowDrag(move: (from: number, to: number) => void) {
    const from = ref<number | null>(null);

    return {
        from,
        start(index: number, event: DragEvent): void {
            from.value = index;

            if (event.dataTransfer) {
                // Firefox only starts a drag that carries data.
                event.dataTransfer.setData('text/plain', String(index));
                event.dataTransfer.effectAllowed = 'move';
            }
        },
        over(event: DragEvent): void {
            if (from.value !== null) {
                event.preventDefault();
            }
        },
        drop(index: number): void {
            if (from.value !== null) {
                move(from.value, index);
                from.value = null;
            }
        },
        end(): void {
            from.value = null;
        },
    };
}
