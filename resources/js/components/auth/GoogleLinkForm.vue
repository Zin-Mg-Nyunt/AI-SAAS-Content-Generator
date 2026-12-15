<script setup lang="ts">
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthActions } from '@/composables/actions/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AuthMode } from '@/types';

/**
 * Link Google to an existing account (HLD B1.2): never linked automatically; the
 * user proves ownership by entering the account password once.
 */
const props = defineProps<{
    /** The account waiting for the link (from the server). */
    email: string | null;
}>();

const emit = defineEmits<{
    switchMode: [mode: AuthMode];
}>();

const auth = useAuthActions();
const password = ref('');
const error = ref<string | undefined>();
const isLinking = ref(false);

async function submit(): Promise<void> {
    if (password.value === '') {
        error.value = 'Password is required.';

        return;
    }

    isLinking.value = true;

    const result = await auth.linkGoogle(props.email ?? '', password.value);

    isLinking.value = false;

    if (result.ok) {
        toast.success(result.message);

        return;
    }

    error.value = result.errors?.password;
    password.value = '';
    toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
}
</script>

<template>
    <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
        <div class="flex flex-col gap-1.5">
            <div class="flex items-center justify-between">
                <Label for="google-link-password">Password</Label>
                <button
                    type="button"
                    class="rounded-sm text-[13px] font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="emit('switchMode', 'forgot')"
                >
                    Forgot password?
                </button>
            </div>
            <PasswordInput
                id="google-link-password"
                v-model="password"
                autocomplete="current-password"
                :aria-invalid="error ? 'true' : undefined"
                aria-describedby="google-link-password-error"
                @input="error = undefined"
            />
            <FieldError id="google-link-password-error" :message="error" />
        </div>

        <Button type="submit" class="h-10 w-full" :disabled="isLinking">
            <Spinner v-if="isLinking" class="size-4" />
            {{ isLinking ? 'Connecting…' : 'Log in and connect Google' }}
        </Button>
    </form>
</template>
