<script setup lang="ts">
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useResendVerification } from '@/composables/useResendVerification';
import type { AuthMode } from '@/types';

/** Expired verification link (HLD P2e, D-019, B1.1): resend is limited to once a minute. */
const props = defineProps<{
    email: string | null;
}>();

const emit = defineEmits<{
    switchMode: [mode: AuthMode];
}>();

const { isSending, cooldown, resend } = useResendVerification();

const label = computed(() => {
    if (isSending.value) {
        return 'Sending…';
    }

    return cooldown.value > 0
        ? `Resend available in ${cooldown.value}s`
        : 'Resend verification email';
});
</script>

<template>
    <div class="flex flex-col gap-3">
        <Button
            class="h-10 w-full"
            :disabled="isSending || cooldown > 0"
            @click="resend(props.email)"
        >
            <Spinner v-if="isSending" class="size-4" />
            {{ label }}
        </Button>
        <p class="text-center text-xs text-subtle-foreground">
            You can resend once a minute.
        </p>
        <Button
            variant="ghost"
            class="w-full"
            @click="emit('switchMode', 'login')"
        >
            Back to log in
        </Button>
    </div>
</template>
