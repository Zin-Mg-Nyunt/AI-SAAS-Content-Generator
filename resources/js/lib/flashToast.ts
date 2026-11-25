import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

/** Errors stay longer than the default 5 s (Design System "Toasts"). */
export const ERROR_TOAST_DURATION_MS = 8000;

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message, {
            duration:
                data.type === 'error' ? ERROR_TOAST_DURATION_MS : undefined,
        });
    });
}
