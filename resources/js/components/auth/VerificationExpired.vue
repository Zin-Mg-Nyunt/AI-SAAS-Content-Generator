<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useVerificationActions } from '@/composables/actions/verification';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AuthMode } from '@/types';

/** Expired verification link (HLD P2e, D-019, B1.1): resend is limited to once a minute. */
const props = defineProps<{
    email: string | null;
}>();

const emit = defineEmits<{
    switchMode: [mode: AuthMode];
}>();

const RESEND_COOLDOWN_SECONDS = 60;

const verification = useVerificationActions();
const isSending = ref(false);
const cooldown = ref(0);
let timer: ReturnType<typeof setInterval> | undefined;

const label = computed(() => {
    if (isSending.value) {
        return 'Sending…';
    }

    return cooldown.value > 0
        ? `Resend available in ${cooldown.value}s`
        : 'Resend verification email';
});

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

async function resend(): Promise<void> {
    isSending.value = true;

    const result = await verification.resend(props.email);

    isSending.value = false;

    if (result.ok) {
        toast.success(result.message);
        startCooldown();

        return;
    }

    toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
}

onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div class="flex flex-col gap-3">
        <Button
            class="h-10 w-full"
            :disabled="isSending || cooldown > 0"
            @click="resend"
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
