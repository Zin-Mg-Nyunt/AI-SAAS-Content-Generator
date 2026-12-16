<script setup lang="ts">
import { Unlink } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSettingsActions } from '@/composables/actions/settings';
import { PASSWORD_MIN_LENGTH } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { useNavTarget } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';
import type { User } from '@/types';

/**
 * Unlink Google (HLD U6, D-041). A password user confirms with the current
 * password. A Google-only user first signs in with Google again (valid 5 minutes),
 * then chooses a password, saved in the same step as the unlink.
 */
const props = defineProps<{
    user: User;
    /** A fresh Google sign-in is on record for this session. */
    reauthenticated: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const settings = useSettingsActions();
const navTarget = useNavTarget();
const reauthenticate = computed(() =>
    navTarget('/settings/google/reauthenticate?tab=profile'),
);

const fields = reactive({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const errors = ref<Record<string, string | undefined>>({});
const busy = ref(false);

const isGoogleOnly = computed(() => !props.user.has_password);
const needsReauth = computed(
    () => isGoogleOnly.value && !props.reauthenticated,
);
const canSubmit = computed(
    () =>
        !busy.value &&
        (isGoogleOnly.value
            ? fields.password !== '' && fields.password_confirmation !== ''
            : fields.current_password !== ''),
);

watch(open, (value) => {
    if (value) {
        fields.current_password = '';
        fields.password = '';
        fields.password_confirmation = '';
        errors.value = {};
    }
});

function clearError(field: keyof typeof fields): void {
    if (errors.value[field]) {
        errors.value = { ...errors.value, [field]: undefined };
    }
}

/** A full page visit: the server sends the browser on to Google (`prompt=login`). */
function continueWithGoogle(): void {
    window.location.assign(toUrl(reauthenticate.value.href));
}

async function submit(): Promise<void> {
    if (!canSubmit.value) {
        return;
    }

    busy.value = true;

    const result = await settings.unlinkGoogle(
        isGoogleOnly.value
            ? {
                  password: fields.password,
                  password_confirmation: fields.password_confirmation,
              }
            : { current_password: fields.current_password },
    );

    busy.value = false;

    if (!result.ok) {
        errors.value = result.errors ?? {};

        if (result.message) {
            toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
        }

        return;
    }

    open.value = false;

    if (result.message) {
        toast.success(result.message);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md" :show-close-button="false">
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground"
                    aria-hidden="true"
                >
                    <Unlink class="size-4" />
                </span>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <DialogTitle>Unlink Google?</DialogTitle>
                    <DialogDescription>
                        <template v-if="!isGoogleOnly">
                            You'll sign in with your email and password only.
                            Enter your current password to confirm.
                        </template>
                        <template v-else-if="needsReauth">
                            You sign in with Google only. First sign in with
                            Google again to confirm it's you, then choose a
                            password to sign in with from now on.
                        </template>
                        <template v-else>
                            Choose a password. From now on you'll sign in with
                            {{ user.email }} and this password.
                        </template>
                    </DialogDescription>
                </div>
            </DialogHeader>

            <form
                v-if="!needsReauth"
                id="google-unlink-form"
                class="flex flex-col gap-4"
                novalidate
                @submit.prevent="submit"
            >
                <div v-if="!isGoogleOnly" class="flex flex-col gap-1.5">
                    <Label for="unlink-current-password"
                        >Current password</Label
                    >
                    <PasswordInput
                        id="unlink-current-password"
                        v-model="fields.current_password"
                        autocomplete="current-password"
                        :aria-invalid="
                            errors.current_password ? 'true' : undefined
                        "
                        aria-describedby="unlink-current-password-error"
                        @input="clearError('current_password')"
                    />
                    <FieldError
                        id="unlink-current-password-error"
                        :message="errors.current_password"
                    />
                </div>
                <template v-else>
                    <div class="flex flex-col gap-1.5">
                        <Label for="unlink-new-password">New password</Label>
                        <PasswordInput
                            id="unlink-new-password"
                            v-model="fields.password"
                            autocomplete="new-password"
                            :aria-invalid="errors.password ? 'true' : undefined"
                            aria-describedby="unlink-new-password-hint unlink-new-password-error"
                            @input="clearError('password')"
                        />
                        <p
                            id="unlink-new-password-hint"
                            class="text-xs text-muted-foreground"
                        >
                            At least {{ PASSWORD_MIN_LENGTH }} characters, not
                            found in known breaches.
                        </p>
                        <FieldError
                            id="unlink-new-password-error"
                            :message="errors.password"
                        />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="unlink-confirm-password"
                            >Confirm new password</Label
                        >
                        <PasswordInput
                            id="unlink-confirm-password"
                            v-model="fields.password_confirmation"
                            autocomplete="new-password"
                        />
                    </div>
                </template>
                <FieldError id="google-unlink-error" :message="errors.google" />
            </form>

            <DialogFooter>
                <Button variant="outline" :disabled="busy" @click="open = false"
                    >Cancel</Button
                >
                <Button
                    v-if="needsReauth"
                    :disabled="!reauthenticate.available"
                    @click="continueWithGoogle"
                >
                    Continue with Google
                </Button>
                <Button
                    v-else
                    type="submit"
                    form="google-unlink-form"
                    :disabled="!canSubmit"
                >
                    <Spinner v-if="busy" class="size-4" />
                    Unlink Google
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
