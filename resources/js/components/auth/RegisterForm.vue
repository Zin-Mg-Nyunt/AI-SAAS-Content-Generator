<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AuthDivider from '@/components/auth/AuthDivider.vue';
import GoogleButton from '@/components/auth/GoogleButton.vue';
import FieldError from '@/components/FieldError.vue';
import LegalDialog from '@/components/landing/LegalDialog.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthActions } from '@/composables/actions/auth';
import type { FieldErrors, RegisterFields } from '@/lib/auth';
import { PASSWORD_MIN_LENGTH, validateRegister } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AuthMode } from '@/types';

/** Register mode (HLD A5, B1.1): the server re-validates and rejects breached passwords. */
const props = defineProps<{
    serverErrors: Record<string, string>;
    siteName: string;
    intended: string | null;
}>();

const emit = defineEmits<{
    switchMode: [mode: AuthMode];
}>();

const auth = useAuthActions();
const fields = reactive<RegisterFields>({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    terms: false,
});
const errors = ref<FieldErrors<RegisterFields>>({ ...props.serverErrors });
const isSubmitting = ref(false);
const legalDocument = ref<'terms' | 'privacy' | null>(null);

watch(
    () => props.serverErrors,
    (serverErrors) => (errors.value = { ...serverErrors }),
);

function clearError(field: keyof RegisterFields): void {
    if (errors.value[field]) {
        errors.value = { ...errors.value, [field]: undefined };
    }
}

async function submit(): Promise<void> {
    errors.value = validateRegister(fields);

    if (Object.keys(errors.value).length > 0) {
        return;
    }

    isSubmitting.value = true;

    const result = await auth.register({
        ...fields,
        name: fields.name.trim(),
        email: fields.email.trim(),
        intended: props.intended,
    });

    isSubmitting.value = false;

    if (result.ok) {
        // An empty message: the next page (dashboard, intended page) speaks for itself.
        if (result.message) {
            toast.success(result.message);
        }

        return;
    }

    if (result.errors) {
        errors.value = result.errors as FieldErrors<RegisterFields>;
    }

    toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
}
</script>

<template>
    <div class="flex flex-col">
        <GoogleButton :intended="intended" />
        <AuthDivider />

        <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
            <div class="flex flex-col gap-1.5">
                <Label for="register-name">Name</Label>
                <Input
                    id="register-name"
                    v-model="fields.name"
                    autocomplete="name"
                    placeholder="Your name"
                    :aria-invalid="errors.name ? 'true' : undefined"
                    aria-describedby="register-name-error"
                    @input="clearError('name')"
                />
                <FieldError id="register-name-error" :message="errors.name" />
            </div>

            <div class="flex flex-col gap-1.5">
                <Label for="register-email">Email</Label>
                <Input
                    id="register-email"
                    v-model="fields.email"
                    type="email"
                    autocomplete="email"
                    placeholder="you@company.com"
                    :aria-invalid="errors.email ? 'true' : undefined"
                    aria-describedby="register-email-error"
                    @input="clearError('email')"
                />
                <FieldError id="register-email-error" :message="errors.email" />
            </div>

            <div class="flex flex-col gap-1.5">
                <Label for="register-password">Password</Label>
                <PasswordInput
                    id="register-password"
                    v-model="fields.password"
                    autocomplete="new-password"
                    :aria-invalid="errors.password ? 'true' : undefined"
                    aria-describedby="register-password-hint register-password-error"
                    @input="clearError('password')"
                />
                <p
                    v-if="!errors.password"
                    id="register-password-hint"
                    class="text-xs text-subtle-foreground"
                >
                    Use {{ PASSWORD_MIN_LENGTH }}+ characters. Passwords found
                    in known data breaches are not accepted.
                </p>
                <FieldError
                    id="register-password-error"
                    :message="errors.password"
                />
            </div>

            <div class="flex flex-col gap-1.5">
                <Label for="register-password-confirmation"
                    >Confirm password</Label
                >
                <PasswordInput
                    id="register-password-confirmation"
                    v-model="fields.password_confirmation"
                    autocomplete="new-password"
                    :aria-invalid="
                        errors.password_confirmation ? 'true' : undefined
                    "
                    aria-describedby="register-password-confirmation-error"
                    @input="clearError('password_confirmation')"
                />
                <FieldError
                    id="register-password-confirmation-error"
                    :message="errors.password_confirmation"
                />
            </div>

            <div class="flex flex-col gap-1.5">
                <div class="flex items-start gap-2">
                    <Checkbox
                        id="register-terms"
                        v-model="fields.terms"
                        class="mt-0.5"
                        :aria-invalid="errors.terms ? 'true' : undefined"
                        aria-describedby="register-terms-error"
                        @update:model-value="clearError('terms')"
                    />
                    <Label for="register-terms" class="leading-5 font-normal">
                        <span>
                            I agree to the
                            <button
                                type="button"
                                class="font-medium text-link hover:underline"
                                @click.prevent="legalDocument = 'terms'"
                            >
                                Terms of Service
                            </button>
                            and
                            <button
                                type="button"
                                class="font-medium text-link hover:underline"
                                @click.prevent="legalDocument = 'privacy'"
                            >
                                Privacy Policy
                            </button>
                        </span>
                    </Label>
                </div>
                <FieldError id="register-terms-error" :message="errors.terms" />
            </div>

            <Button type="submit" class="h-10 w-full" :disabled="isSubmitting">
                <Spinner v-if="isSubmitting" class="size-4" />
                {{ isSubmitting ? 'Creating account…' : 'Create account' }}
            </Button>
        </form>

        <p class="mt-5 text-center text-[13px] text-muted-foreground">
            Already have an account?
            <button
                type="button"
                class="rounded-sm font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                @click="emit('switchMode', 'login')"
            >
                Log in
            </button>
        </p>

        <LegalDialog
            :document="legalDocument"
            :site-name="siteName"
            @close="legalDocument = null"
        />
    </div>
</template>
