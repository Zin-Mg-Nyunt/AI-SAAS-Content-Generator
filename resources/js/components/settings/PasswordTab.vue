<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSettingsActions } from '@/composables/actions/settings';
import type { FieldErrors } from '@/lib/auth';
import { PASSWORD_MIN_LENGTH } from '@/lib/auth';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { useNavTarget } from '@/lib/navigation';
import type { PasswordChangeFields } from '@/lib/settings';
import { validatePasswordChange } from '@/lib/settings';
import type { User } from '@/types';
import SettingsCard from './SettingsCard.vue';

/**
 * Password tab (HLD U6, B1.3, design p8–p9). Password users change it (other
 * sessions are signed out); Google-only users get a link to set a first password.
 */
const props = defineProps<{
    user: User;
    /** Field errors from the server (`errors` prop). */
    serverErrors: Record<string, string>;
}>();

const settings = useSettingsActions();
const navTarget = useNavTarget();
const forgot = computed(() => navTarget('/auth?mode=forgot'));

const fields = reactive<PasswordChangeFields>({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const errors = ref<FieldErrors<PasswordChangeFields>>({});
const isSaving = ref(false);
const isSending = ref(false);

watch(
    () => props.serverErrors,
    (value) => {
        errors.value = { ...value };
    },
    { immediate: true },
);

function clearError(field: keyof PasswordChangeFields): void {
    if (errors.value[field]) {
        errors.value = { ...errors.value, [field]: undefined };
    }
}

function fail(message: string): void {
    if (message) {
        toast.error(message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

/** Empty when the server's own toast already said it. */
function succeed(message: string): void {
    if (message) {
        toast.success(message);
    }
}

async function save(): Promise<void> {
    errors.value = validatePasswordChange(fields);

    if (Object.values(errors.value).some(Boolean)) {
        return;
    }

    isSaving.value = true;

    const result = await settings.updatePassword({ ...fields });

    isSaving.value = false;

    if (!result.ok) {
        errors.value = (result.errors ??
            {}) as FieldErrors<PasswordChangeFields>;
        fail(result.message);

        return;
    }

    fields.current_password = '';
    fields.password = '';
    fields.password_confirmation = '';
    succeed(result.message);
}

async function sendSetPasswordLink(): Promise<void> {
    isSending.value = true;

    const result = await settings.sendSetPasswordLink();

    isSending.value = false;

    if (result.ok) {
        succeed(result.message);
    } else {
        fail(result.message);
    }
}
</script>

<template>
    <SettingsCard
        v-if="user.has_password"
        title="Password"
        description="Changing it signs you out on all other devices."
    >
        <form
            id="password-form"
            class="flex max-w-md flex-col gap-4"
            novalidate
            @submit.prevent="save"
        >
            <div class="flex flex-col gap-1.5">
                <Label for="current-password">Current password</Label>
                <PasswordInput
                    id="current-password"
                    v-model="fields.current_password"
                    autocomplete="current-password"
                    :aria-invalid="errors.current_password ? 'true' : undefined"
                    aria-describedby="current-password-error"
                    @input="clearError('current_password')"
                />
                <FieldError
                    id="current-password-error"
                    :message="errors.current_password"
                />
                <Link
                    v-if="forgot.available"
                    :href="forgot.href"
                    class="self-start rounded-sm text-xs font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    Forgot your password?
                </Link>
            </div>

            <div class="flex flex-col gap-1.5">
                <Label for="new-password">New password</Label>
                <PasswordInput
                    id="new-password"
                    v-model="fields.password"
                    autocomplete="new-password"
                    :aria-invalid="errors.password ? 'true' : undefined"
                    aria-describedby="new-password-hint new-password-error"
                    @input="clearError('password')"
                />
                <p id="new-password-hint" class="text-xs text-muted-foreground">
                    At least {{ PASSWORD_MIN_LENGTH }} characters, not found in
                    known breaches.
                </p>
                <FieldError
                    id="new-password-error"
                    :message="errors.password"
                />
            </div>

            <div class="flex flex-col gap-1.5">
                <Label for="confirm-password">Confirm new password</Label>
                <PasswordInput
                    id="confirm-password"
                    v-model="fields.password_confirmation"
                    autocomplete="new-password"
                    :aria-invalid="
                        errors.password_confirmation ? 'true' : undefined
                    "
                    aria-describedby="confirm-password-error"
                    @input="clearError('password_confirmation')"
                />
                <FieldError
                    id="confirm-password-error"
                    :message="errors.password_confirmation"
                />
            </div>
        </form>

        <template #footer>
            <Button type="submit" form="password-form" :disabled="isSaving">
                <Spinner v-if="isSaving" class="size-4" />
                Update password
            </Button>
        </template>
    </SettingsCard>

    <SettingsCard
        v-else
        title="Password"
        description="Add a password as a second way to sign in."
    >
        <div class="flex gap-3 rounded-md border border-border bg-muted/40 p-4">
            <KeyRound
                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <div class="flex min-w-0 flex-col gap-2 text-sm">
                <p class="font-semibold">You sign in with Google</p>
                <p class="text-[13px] text-muted-foreground">
                    Set a password to also sign in with your email. We'll send a
                    secure link to
                    <strong
                        class="font-semibold wrap-anywhere text-foreground"
                        >{{ user.email }}</strong
                    >.
                </p>
                <Button
                    size="sm"
                    class="self-start"
                    :disabled="isSending"
                    @click="sendSetPasswordLink"
                >
                    <Spinner v-if="isSending" class="size-3.5" />
                    Set a password
                </Button>
            </div>
        </div>
    </SettingsCard>
</template>
