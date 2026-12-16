<script setup lang="ts">
import { Coins, ShieldAlert, TriangleAlert } from '@lucide/vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSettingsActions } from '@/composables/actions/settings';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { DeleteAccountFields } from '@/lib/settings';
import {
    canConfirmDeletion,
    creditsLabel,
    DELETE_CONFIRMATION_WORD,
} from '@/lib/settings';
import type { AccountDeletionInfo, User } from '@/types';

/**
 * Account deletion dialog (HLD B1.4, F-Q3, design p13–p16). Shows the balance
 * that will be forfeited. Password users confirm with their password, Google-only
 * users with Google; admins also enter a 2FA code; the last active admin is refused.
 */
const props = defineProps<{
    user: User;
    account: AccountDeletionInfo;
}>();

const open = defineModel<boolean>('open', { required: true });

const settings = useSettingsActions();

const fields = reactive<DeleteAccountFields>({
    password: '',
    confirmation: '',
    code: '',
});
const errors = ref<Partial<Record<keyof DeleteAccountFields, string>>>({});
const busy = ref(false);

/** Preview only: the server never offers deletion to a superadmin (D-039). */
const isAdmin = computed(() => props.user.role === 'admin');
const needsPassword = computed(() => props.user.has_password);
const canSubmit = computed(
    () =>
        !busy.value &&
        canConfirmDeletion(fields, {
            password: needsPassword.value,
            code: isAdmin.value,
        }),
);

watch(open, (value) => {
    if (value) {
        fields.password = '';
        fields.confirmation = '';
        fields.code = '';
        errors.value = {};
    }
});

function clearError(field: keyof DeleteAccountFields): void {
    if (errors.value[field]) {
        errors.value = { ...errors.value, [field]: undefined };
    }
}

async function submit(): Promise<void> {
    if (!canSubmit.value) {
        return;
    }

    busy.value = true;

    const result = needsPassword.value
        ? await settings.deleteAccount({ ...fields })
        : await settings.deleteWithGoogle({
              confirmation: fields.confirmation,
              code: fields.code,
          });

    busy.value = false;

    if (!result.ok) {
        errors.value = (result.errors ?? {}) as typeof errors.value;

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
        <!-- The last active admin can't delete the account (HLD B1.4). -->
        <DialogContent
            v-if="account.isLastActiveAdmin"
            class="sm:max-w-md"
            :show-close-button="false"
        >
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-md bg-warning-soft text-warning"
                    aria-hidden="true"
                >
                    <ShieldAlert class="size-4" />
                </span>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <DialogTitle>You can't delete this account</DialogTitle>
                    <DialogDescription>
                        You are the only active admin. Deleting your account
                        would leave nobody able to manage the site. Ask a server
                        operator to create another admin account first.
                    </DialogDescription>
                </div>
            </DialogHeader>
            <DialogFooter>
                <Button @click="open = false">OK</Button>
            </DialogFooter>
        </DialogContent>

        <DialogContent
            v-else
            class="max-h-[90vh] overflow-y-auto sm:max-w-md"
            :show-close-button="false"
        >
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-md bg-danger-soft text-danger"
                    aria-hidden="true"
                >
                    <TriangleAlert class="size-4" />
                </span>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <DialogTitle>
                        {{
                            isAdmin
                                ? 'Delete your admin account?'
                                : 'Delete your account?'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        <template v-if="isAdmin"
                            >Admins also confirm with a 2FA code.</template
                        >
                        <template v-else-if="!needsPassword">
                            You'll confirm by signing in with Google again.
                        </template>
                        <template v-else>
                            This permanently deletes your content, tones and
                            sign-in. It can't be undone.
                        </template>
                    </DialogDescription>
                </div>
            </DialogHeader>

            <div
                class="flex gap-2.5 rounded-md border border-danger/25 bg-danger-soft p-3 text-[13px]"
            >
                <Coins
                    class="mt-0.5 size-4 shrink-0 text-danger"
                    aria-hidden="true"
                />
                <p>
                    <strong class="font-semibold"
                        >You have {{ creditsLabel(account.credits) }}.</strong
                    >
                    All your remaining credits, including purchased credits,
                    will be permanently lost. Unused credits are not refunded.
                </p>
            </div>

            <form
                id="delete-account-form"
                class="flex flex-col gap-4"
                novalidate
                @submit.prevent="submit"
            >
                <div
                    :class="
                        isAdmin && needsPassword
                            ? 'grid grid-cols-1 gap-4 sm:grid-cols-2'
                            : 'contents'
                    "
                >
                    <div
                        v-if="needsPassword"
                        class="flex min-w-0 flex-col gap-1.5"
                    >
                        <Label for="delete-password">Current password</Label>
                        <PasswordInput
                            id="delete-password"
                            v-model="fields.password"
                            autocomplete="current-password"
                            :aria-invalid="errors.password ? 'true' : undefined"
                            aria-describedby="delete-password-error"
                            @input="clearError('password')"
                        />
                        <FieldError
                            id="delete-password-error"
                            :message="errors.password"
                        />
                    </div>
                    <div v-if="isAdmin" class="flex min-w-0 flex-col gap-1.5">
                        <Label for="delete-code">2FA code</Label>
                        <Input
                            id="delete-code"
                            v-model="fields.code"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="6"
                            placeholder="6-digit code"
                            :aria-invalid="errors.code ? 'true' : undefined"
                            aria-describedby="delete-code-error"
                            @input="clearError('code')"
                        />
                        <FieldError
                            id="delete-code-error"
                            :message="errors.code"
                        />
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <Label for="delete-confirmation">
                        Type {{ DELETE_CONFIRMATION_WORD }} to confirm
                    </Label>
                    <Input
                        id="delete-confirmation"
                        v-model="fields.confirmation"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        :aria-invalid="errors.confirmation ? 'true' : undefined"
                        aria-describedby="delete-confirmation-error"
                        @input="clearError('confirmation')"
                    />
                    <FieldError
                        id="delete-confirmation-error"
                        :message="errors.confirmation"
                    />
                </div>
            </form>

            <DialogFooter>
                <Button variant="outline" :disabled="busy" @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="delete-account-form"
                    variant="destructive"
                    :disabled="!canSubmit"
                >
                    <Spinner v-if="busy" class="size-4" />
                    {{
                        needsPassword
                            ? 'Permanently delete account'
                            : 'Continue with Google'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
