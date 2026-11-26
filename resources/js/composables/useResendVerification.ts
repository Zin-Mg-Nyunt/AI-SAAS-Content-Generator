import type { Ref } from 'vue';
import { onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';
import { useVerificationActions } from '@/composables/actions/verification';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';

/** HLD B1.1: verification emails can be resent once a minute (starting value). */
export const RESEND_COOLDOWN_SECONDS = 60;

/**
 * Resends the verification email and counts down before the next resend is
 * allowed. Used by the verify-email banner and the expired-link screen.
 */
export function useResendVerification(): {
    isSending: Ref<boolean>;
    cooldown: Ref<number>;
    resend: (email?: string | null) => Promise<void>;
} {
    const verification = useVerificationActions();
    const isSending = ref(false);
    const cooldown = ref(0);
    let timer: ReturnType<typeof setInterval> | undefined;

    function startCooldown(): void {
        cooldown.value = RESEND_COOLDOWN_SECONDS;
        clearInterval(timer);
        timer = setInterval(() => {
            cooldown.value -= 1;

            if (cooldown.value <= 0) {
                clearInterval(timer);
            }
        }, 1000);
    }

    async function resend(email?: string | null): Promise<void> {
        if (isSending.value || cooldown.value > 0) {
            return;
        }

        isSending.value = true;

        const result = await verification.resend(email);

        isSending.value = false;

        if (result.ok) {
            toast.success(result.message);
            startCooldown();

            return;
        }

        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }

    onBeforeUnmount(() => clearInterval(timer));

    return { isSending, cooldown, resend };
}
