<script setup lang="ts">
import { reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthActions } from '@/composables/actions/auth';
import type { FieldErrors, NewPasswordFields } from '@/lib/auth';
import { PASSWORD_MIN_LENGTH, validateNewPassword } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AuthMode } from '@/types';

/**
 * Reset / set password (HLD A3 P2b, A5, B1.3): signs out every other session and,
 * for an unverified account, also verifies the email (F-13).
 */
const props = defineProps<{
    token: string | null;
    email: string | null;
    linkExpired: boolean;
}>();

const emit = defineEmits<{
    switchMode: [mode: AuthMode];
}>();

const auth = useAuthActions();
const fields = reactive<NewPasswordFields>({
    password: '',
    password_confirmation: '',
});
const errors = ref<FieldErrors<NewPasswordFields>>({});
const isSaving = ref(false);

async function submit(): Promise<void> {
    errors.value = validateNewPassword(fields);

    if (Object.keys(errors.value).length > 0) {
        return;
    }

    isSaving.value = true;

    const result = await auth.resetPassword({
        token: props.token ?? '',
        email: props.email ?? '',
        ...fields,
    });

    isSaving.value = false;

    if (!result.ok) {
        if (result.errors) {
            errors.value = result.errors as FieldErrors<NewPasswordFields>;
        }

        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    emit('switchMode', 'login');
}

function requestNewLink(): void {
    emit('switchMode', 'forgot');
}
</script>

<template>
    <div v-if="linkExpired" class="flex flex-col gap-4">
        <Button class="w-full" @click="requestNewLink">Send a new link</Button>
    </div>

    <form
        v-else
        class="flex flex-col gap-4"
        novalidate
        @submit.prevent="submit"
    >
        <div class="flex flex-col gap-1.5">
            <Label for="reset-password">New password</Label>
            <PasswordInput
                id="reset-password"
                v-model="fields.password"
                autocomplete="new-password"
                :aria-invalid="errors.password ? 'true' : undefined"
                aria-describedby="reset-password-hint reset-password-error"
                @input="errors.password = undefined"
            />
            <p
                v-if="!errors.password"
                id="reset-password-hint"
                class="text-xs text-subtle-foreground"
            >
                At least {{ PASSWORD_MIN_LENGTH }} characters.
            </p>
            <FieldError id="reset-password-error" :message="errors.password" />
        </div>

        <div class="flex flex-col gap-1.5">
            <Label for="reset-password-confirmation"
                >Confirm new password</Label
            >
            <PasswordInput
                id="reset-password-confirmation"
                v-model="fields.password_confirmation"
                autocomplete="new-password"
                :aria-invalid="
                    errors.password_confirmation ? 'true' : undefined
                "
                aria-describedby="reset-password-confirmation-error"
                @input="errors.password_confirmation = undefined"
            />
            <FieldError
                id="reset-password-confirmation-error"
                :message="errors.password_confirmation"
            />
        </div>

        <Button type="submit" class="h-10 w-full" :disabled="isSaving">
            <Spinner v-if="isSaving" class="size-4" />
            {{ isSaving ? 'Saving…' : 'Reset password' }}
        </Button>
    </form>
</template>
