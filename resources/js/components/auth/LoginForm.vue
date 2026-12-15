<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AuthAlert from '@/components/auth/AuthAlert.vue';
import AuthDivider from '@/components/auth/AuthDivider.vue';
import GoogleButton from '@/components/auth/GoogleButton.vue';
import FieldError from '@/components/FieldError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthActions } from '@/composables/actions/auth';
import type { FieldErrors, LoginFields } from '@/lib/auth';
import { validateLogin } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AuthMode, AuthNotice } from '@/types';

/**
 * Login mode (HLD A5, B1.1). Server errors for the whole attempt (wrong
 * credentials, too many attempts) arrive as `errors.email` and show as a banner;
 * suspension arrives as `notice` with the support email.
 */
const props = defineProps<{
    serverErrors: Record<string, string>;
    notice: AuthNotice | null;
    supportEmail: string | null;
    intended: string | null;
}>();

const emit = defineEmits<{
    switchMode: [mode: AuthMode];
}>();

const auth = useAuthActions();
const fields = reactive<LoginFields>({ email: '', password: '' });
const remember = ref(false);
const errors = ref<FieldErrors<LoginFields>>({});
const banner = ref<string | undefined>(props.serverErrors.email);
const isSubmitting = ref(false);

watch(
    () => props.serverErrors.email,
    (message) => (banner.value = message),
);

async function submit(): Promise<void> {
    errors.value = validateLogin(fields);

    if (Object.keys(errors.value).length > 0) {
        return;
    }

    banner.value = undefined;
    isSubmitting.value = true;

    const result = await auth.login({
        email: fields.email.trim(),
        password: fields.password,
        remember: remember.value,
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

    if (result.errors?.email) {
        banner.value = result.errors.email;
        fields.password = '';

        return;
    }

    toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
}
</script>

<template>
    <div class="flex flex-col">
        <GoogleButton :intended="intended" />
        <AuthDivider />

        <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
            <AuthAlert v-if="notice" :title="notice.title">
                <p v-if="supportEmail">
                    Contact
                    <a
                        :href="`mailto:${supportEmail}`"
                        class="font-medium underline"
                        >{{ supportEmail }}</a
                    >
                    if you think this is a mistake.
                </p>
            </AuthAlert>
            <AuthAlert v-else-if="banner" :title="banner" />

            <div class="flex flex-col gap-1.5">
                <Label for="login-email">Email</Label>
                <Input
                    id="login-email"
                    v-model="fields.email"
                    type="email"
                    autocomplete="email"
                    placeholder="you@company.com"
                    :aria-invalid="errors.email ? 'true' : undefined"
                    aria-describedby="login-email-error"
                />
                <FieldError id="login-email-error" :message="errors.email" />
            </div>

            <div class="flex flex-col gap-1.5">
                <div class="flex items-center justify-between">
                    <Label for="login-password">Password</Label>
                    <button
                        type="button"
                        class="rounded-sm text-[13px] font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="emit('switchMode', 'forgot')"
                    >
                        Forgot password?
                    </button>
                </div>
                <PasswordInput
                    id="login-password"
                    v-model="fields.password"
                    autocomplete="current-password"
                    :aria-invalid="errors.password ? 'true' : undefined"
                    aria-describedby="login-password-error"
                />
                <FieldError
                    id="login-password-error"
                    :message="errors.password"
                />
            </div>

            <div class="flex items-center gap-2">
                <Checkbox id="login-remember" v-model="remember" />
                <Label for="login-remember" class="font-normal"
                    >Remember me</Label
                >
            </div>

            <Button type="submit" class="h-10 w-full" :disabled="isSubmitting">
                <Spinner v-if="isSubmitting" class="size-4" />
                {{ isSubmitting ? 'Logging in…' : 'Log in' }}
            </Button>
        </form>

        <p class="mt-5 text-center text-[13px] text-muted-foreground">
            No account?
            <button
                type="button"
                class="rounded-sm font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                @click="emit('switchMode', 'register')"
            >
                Create one
            </button>
        </p>
    </div>
</template>
