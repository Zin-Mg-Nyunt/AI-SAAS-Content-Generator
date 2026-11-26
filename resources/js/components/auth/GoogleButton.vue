<script setup lang="ts">
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAuthActions } from '@/composables/actions/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';

/** "Continue with Google" (HLD B1.2): Socialite redirect in Stage D. */
const props = defineProps<{
    intended: string | null;
    disabled?: boolean;
}>();

const auth = useAuthActions();
const isRedirecting = ref(false);

async function continueWithGoogle(): Promise<void> {
    isRedirecting.value = true;

    const result = await auth.continueWithGoogle(props.intended);

    isRedirecting.value = false;

    if (!result.ok) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }
}
</script>

<template>
    <Button
        type="button"
        variant="outline"
        class="h-10 w-full"
        :disabled="disabled || isRedirecting"
        @click="continueWithGoogle"
    >
        <Spinner v-if="isRedirecting" class="size-4" />
        <svg v-else class="size-4" viewBox="0 0 24 24" aria-hidden="true">
            <path
                fill="#4285F4"
                d="M23.5 12.27c0-.82-.07-1.6-.2-2.36H12v4.47h6.45a5.52 5.52 0 0 1-2.4 3.62v3h3.88c2.27-2.09 3.57-5.17 3.57-8.73Z"
            />
            <path
                fill="#34A853"
                d="M12 24c3.24 0 5.96-1.07 7.94-2.91l-3.88-3a7.2 7.2 0 0 1-10.73-3.78H1.32v3.09A12 12 0 0 0 12 24Z"
            />
            <path
                fill="#FBBC05"
                d="M5.33 14.31a7.2 7.2 0 0 1 0-4.62V6.6H1.32a12 12 0 0 0 0 10.8l4.01-3.09Z"
            />
            <path
                fill="#EA4335"
                d="M12 4.77c1.76 0 3.34.61 4.59 1.8l3.44-3.44A11.97 11.97 0 0 0 1.32 6.6l4.01 3.09A7.17 7.17 0 0 1 12 4.77Z"
            />
        </svg>
        Continue with Google
    </Button>
</template>
