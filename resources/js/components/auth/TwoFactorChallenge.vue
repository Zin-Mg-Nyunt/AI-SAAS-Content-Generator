<script setup lang="ts">
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import AuthCodeInput from '@/components/auth/AuthCodeInput.vue';
import FieldError from '@/components/FieldError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTwoFactorActions } from '@/composables/actions/twoFactor';
import type { AuthHeading } from '@/lib/auth';
import { isCompleteCode, normaliseRecoveryCode } from '@/lib/twoFactor';

/**
 * Admin 2FA challenge (HLD A3 P2d, A5, G-22): a 6-digit code or one single-use
 * recovery code. Rate limited by the server (5 per minute).
 */
const emit = defineEmits<{
    heading: [heading: AuthHeading | null];
    logout: [];
}>();

const twoFactor = useTwoFactorActions();

const useRecovery = ref(false);
const code = ref('');
const recoveryCode = ref('');
const error = ref<string | undefined>();
const isVerifying = ref(false);

function toggleRecovery(): void {
    useRecovery.value = !useRecovery.value;
    error.value = undefined;
    emit(
        'heading',
        useRecovery.value
            ? {
                  title: 'Use a recovery code',
                  subtitle: 'Each recovery code can be used once.',
              }
            : null,
    );
}

/**
 * Clears the error when the user types again. Emptying the boxes after a failed
 * attempt also emits an update, which must not hide the error just shown.
 */
function clearErrorOnInput(value: string): void {
    if (value !== '') {
        error.value = undefined;
    }
}

async function verify(): Promise<void> {
    if (useRecovery.value && normaliseRecoveryCode(recoveryCode.value) === '') {
        error.value = 'Enter one of your recovery codes.';

        return;
    }

    if (!useRecovery.value && !isCompleteCode(code.value)) {
        error.value = 'Enter the 6-digit code from your authenticator app.';

        return;
    }

    isVerifying.value = true;

    const result = await twoFactor.challenge(
        useRecovery.value
            ? { recovery_code: normaliseRecoveryCode(recoveryCode.value) }
            : { code: code.value },
    );

    isVerifying.value = false;

    if (result.ok) {
        // An empty message: the next page (dashboard, intended page) speaks for itself.
        if (result.message) {
            toast.success(result.message);
        }

        return;
    }

    error.value =
        result.errors?.code ?? result.errors?.recovery_code ?? result.message;
    code.value = '';
}
</script>

<template>
    <form class="flex flex-col gap-4" novalidate @submit.prevent="verify">
        <div
            v-if="!useRecovery"
            class="flex flex-col items-center gap-2 text-center"
        >
            <Label for="two-factor-code" class="sr-only">6-digit code</Label>
            <AuthCodeInput
                id="two-factor-code"
                v-model="code"
                :disabled="isVerifying"
                :invalid="Boolean(error)"
                described-by="two-factor-code-error"
                @update:model-value="clearErrorOnInput"
            />
            <FieldError id="two-factor-code-error" :message="error" />
        </div>

        <div v-else class="flex flex-col gap-1.5">
            <Label for="two-factor-recovery">Recovery code</Label>
            <Input
                id="two-factor-recovery"
                v-model="recoveryCode"
                autocomplete="one-time-code"
                class="font-mono"
                :aria-invalid="error ? 'true' : undefined"
                aria-describedby="two-factor-recovery-error"
                @input="error = undefined"
            />
            <FieldError id="two-factor-recovery-error" :message="error" />
        </div>

        <Button type="submit" class="h-10 w-full" :disabled="isVerifying">
            <Spinner v-if="isVerifying" class="size-4" />
            {{ isVerifying ? 'Verifying…' : 'Verify' }}
        </Button>

        <button
            type="button"
            class="self-center rounded-sm text-[13px] font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            @click="toggleRecovery"
        >
            {{
                useRecovery
                    ? 'Use authenticator code'
                    : 'Use a recovery code instead'
            }}
        </button>
        <Button
            type="button"
            variant="ghost"
            class="w-full"
            @click="emit('logout')"
        >
            Log out
        </Button>
    </form>
</template>
