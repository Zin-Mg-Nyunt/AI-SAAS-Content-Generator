<script setup lang="ts">
import { MailCheck } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import BackToLogin from '@/components/auth/BackToLogin.vue';
import FieldError from '@/components/FieldError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthActions } from '@/composables/actions/auth';
import { validateEmailField } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AuthMode } from '@/types';

/**
 * Forgot password (HLD A3 P2a, A5): also how Google-only users set a first password.
 * The confirmation never reveals whether an account exists for the email.
 */
const emit = defineEmits<{
    switchMode: [mode: AuthMode];
    heading: [heading: { title: string; subtitle: string } | null];
}>();

const auth = useAuthActions();
const email = ref('');
const error = ref<string | undefined>();
const isSending = ref(false);
const sentTo = ref<string | null>(null);

async function submit(): Promise<void> {
    error.value = validateEmailField(email.value).email;

    if (error.value) {
        return;
    }

    isSending.value = true;

    const result = await auth.forgotPassword(email.value.trim());

    isSending.value = false;

    if (!result.ok) {
        error.value = result.errors?.email;
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    sentTo.value = email.value.trim();
    emit('heading', { title: 'Check your inbox', subtitle: '' });
}
</script>

<template>
    <div v-if="sentTo" class="flex flex-col items-center gap-4 text-center">
        <span
            class="flex size-12 items-center justify-center rounded-full bg-accent text-accent-foreground"
        >
            <MailCheck class="size-6" aria-hidden="true" />
        </span>
        <p class="text-sm text-muted-foreground">
            If an account exists for
            <strong class="text-foreground">{{ sentTo }}</strong
            >, we've sent a link to reset your password. It expires in 60
            minutes.
        </p>
        <Button class="w-full" @click="emit('switchMode', 'login')">
            Back to log in
        </Button>
        <p class="text-xs text-subtle-foreground">
            Didn't get it? Check spam, or try again in 1 minute.
        </p>
    </div>

    <form
        v-else
        class="flex flex-col gap-4"
        novalidate
        @submit.prevent="submit"
    >
        <BackToLogin @click="emit('switchMode', 'login')" />

        <div class="flex flex-col gap-1.5">
            <Label for="forgot-email">Email</Label>
            <Input
                id="forgot-email"
                v-model="email"
                type="email"
                autocomplete="email"
                placeholder="you@company.com"
                :aria-invalid="error ? 'true' : undefined"
                aria-describedby="forgot-email-error"
                @input="error = undefined"
            />
            <FieldError id="forgot-email-error" :message="error" />
        </div>

        <Button type="submit" class="h-10 w-full" :disabled="isSending">
            <Spinner v-if="isSending" class="size-4" />
            {{ isSending ? 'Sending…' : 'Send reset link' }}
        </Button>
    </form>
</template>
