<script setup lang="ts">
import { MailWarning } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useResendVerification } from '@/composables/useResendVerification';

/**
 * Shown on every user page until the email is verified (HLD A2, A6): generating
 * and buying credits need a verified email; the signup bonus arrives on verification.
 */
defineProps<{
    email: string;
}>();

const { isSending, cooldown, resend } = useResendVerification();
</script>

<template>
    <div
        role="status"
        class="flex flex-col gap-3 border-b border-warning/20 bg-warning-soft px-4 py-3 text-[13px] text-warning sm:flex-row sm:items-center sm:justify-between sm:px-6"
    >
        <p class="flex items-start gap-2">
            <MailWarning class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <span>
                <strong class="font-semibold"
                    >Verify your email to start generating.</strong
                >
                We sent a link to {{ email }}. Your free credits are added when
                you verify.
            </span>
        </p>
        <Button
            variant="outline"
            size="sm"
            class="shrink-0 bg-card text-foreground"
            :disabled="isSending || cooldown > 0"
            @click="resend()"
        >
            <Spinner v-if="isSending" class="size-3.5" />
            {{
                cooldown > 0
                    ? `Resend available in ${cooldown}s`
                    : 'Resend verification email'
            }}
        </Button>
    </div>
</template>
