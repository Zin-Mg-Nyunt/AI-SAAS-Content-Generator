<script setup lang="ts">
import { CircleCheck, Mail } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSettingsActions } from '@/composables/actions/settings';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { useNavTarget } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';
import { validateEmailChange } from '@/lib/settings';
import type { PendingEmailChange, User } from '@/types';
import SettingsCard from './SettingsCard.vue';

/**
 * Email tab (HLD U6, B1.3, design p7): a link goes to the new address; the
 * current email stays active until it is confirmed. Resend and Cancel while pending.
 * Asking for a change needs a recent password confirmation (the server opens it and
 * the user sends again), or for a Google-only user a fresh Google sign-in (D-044).
 */
const props = defineProps<{
    user: User;
    pendingEmailChange: PendingEmailChange | null;
    /** Field errors from the server (`errors` prop). */
    serverErrors: Record<string, string>;
}>();

const settings = useSettingsActions();
const navTarget = useNavTarget();
const reauthenticate = computed(() =>
    navTarget('/settings/google/reauthenticate?tab=email'),
);
/** Set when the server asks a Google-only user to sign in with Google again. */
const reauthMessage = ref<string | undefined>(
    props.serverErrors.reauthenticate,
);
watch(
    () => props.serverErrors.reauthenticate,
    (value) => {
        reauthMessage.value = value;
    },
);

function continueWithGoogle(): void {
    window.location.assign(toUrl(reauthenticate.value.href));
}

const pending = ref<PendingEmailChange | null>(props.pendingEmailChange);
watch(
    () => props.pendingEmailChange,
    (value) => {
        pending.value = value;
    },
);

const newEmail = ref('');
const error = ref<string>();
const busy = ref<'send' | 'resend' | 'cancel' | null>(null);

function fail(message: string): void {
    if (message) {
        toast.error(message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

function succeed(message: string): void {
    if (message) {
        toast.success(message);
    }
}

async function send(): Promise<void> {
    error.value = validateEmailChange(newEmail.value, props.user.email).email;

    if (error.value) {
        return;
    }

    busy.value = 'send';

    const email = newEmail.value.trim();
    const result = await settings.requestEmailChange(email);

    busy.value = null;

    if (!result.ok) {
        error.value = result.errors?.email;
        reauthMessage.value = result.errors?.reauthenticate;
        fail(reauthMessage.value ? '' : result.message);

        return;
    }

    pending.value = props.pendingEmailChange ?? {
        email,
        expires_at: new Date(Date.now() + 60 * 60 * 1000).toISOString(),
    };
    newEmail.value = '';
    reauthMessage.value = undefined;
    succeed(result.message);
}

async function resend(): Promise<void> {
    busy.value = 'resend';

    const result = await settings.resendEmailChange();

    busy.value = null;

    if (result.ok) {
        succeed(result.message);
    } else {
        fail(result.message);
    }
}

async function cancel(): Promise<void> {
    busy.value = 'cancel';

    const result = await settings.cancelEmailChange();

    busy.value = null;

    if (!result.ok) {
        fail(result.message);

        return;
    }

    pending.value = null;
    succeed(result.message);
}
</script>

<template>
    <SettingsCard
        title="Email"
        description="We'll send a link to confirm the new address."
    >
        <div class="flex flex-col gap-1.5">
            <p class="text-sm font-medium">Current email</p>
            <!-- A div, not a p: Badge renders a div, which a p may not contain. -->
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="wrap-anywhere">{{ user.email }}</span>
                <Badge
                    v-if="user.email_verified_at"
                    variant="secondary"
                    class="gap-1 bg-success-soft text-success"
                >
                    <CircleCheck class="size-3" aria-hidden="true" />
                    Verified
                </Badge>
                <Badge
                    v-else
                    variant="secondary"
                    class="bg-warning-soft text-warning"
                >
                    Not verified
                </Badge>
            </div>
        </div>

        <div
            v-if="pending"
            role="status"
            class="flex gap-3 rounded-md border border-info/20 bg-info-soft p-4 text-sm"
        >
            <Mail class="mt-0.5 size-4 shrink-0 text-info" aria-hidden="true" />
            <div class="flex min-w-0 flex-col gap-2">
                <p class="font-semibold">Confirm your new email</p>
                <p class="text-[13px] text-muted-foreground">
                    We sent a link to
                    <strong
                        class="font-semibold wrap-anywhere text-foreground"
                        >{{ pending.email }}</strong
                    >. Your current email stays active until you confirm. The
                    link expires in 60 minutes.
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        class="bg-card"
                        :disabled="busy !== null"
                        @click="resend"
                    >
                        <Spinner v-if="busy === 'resend'" class="size-3.5" />
                        Resend link
                    </Button>
                    <Button
                        size="sm"
                        variant="ghost"
                        :disabled="busy !== null"
                        @click="cancel"
                    >
                        <Spinner v-if="busy === 'cancel'" class="size-3.5" />
                        Cancel change
                    </Button>
                </div>
            </div>
        </div>

        <div
            v-if="reauthMessage && !pending"
            role="alert"
            class="flex gap-3 rounded-md border border-border bg-muted/40 p-4 text-sm"
        >
            <span
                class="mt-0.5 shrink-0 font-semibold text-muted-foreground"
                aria-hidden="true"
                >G</span
            >
            <div class="flex min-w-0 flex-col gap-2">
                <p class="font-semibold">{{ reauthMessage }}</p>
                <p class="text-[13px] text-muted-foreground">
                    You sign in with Google, so confirm it's you with Google,
                    then send the link again.
                </p>
                <Button
                    size="sm"
                    class="self-start"
                    :disabled="!reauthenticate.available"
                    @click="continueWithGoogle"
                >
                    Continue with Google
                </Button>
            </div>
        </div>

        <form
            class="flex max-w-md flex-col gap-1.5"
            novalidate
            @submit.prevent="send"
        >
            <Label for="new-email">New email</Label>
            <div class="flex flex-col gap-2 sm:flex-row">
                <Input
                    id="new-email"
                    v-model="newEmail"
                    type="email"
                    autocomplete="email"
                    placeholder="name@company.com"
                    :disabled="pending !== null"
                    :aria-invalid="error ? 'true' : undefined"
                    aria-describedby="new-email-error new-email-hint"
                    @input="error = undefined"
                />
                <Button
                    v-if="!pending"
                    type="submit"
                    class="shrink-0"
                    :disabled="busy !== null"
                >
                    <Spinner v-if="busy === 'send'" class="size-4" />
                    Send link
                </Button>
            </div>
            <FieldError id="new-email-error" :message="error" />
            <p
                v-if="pending"
                id="new-email-hint"
                class="text-xs text-muted-foreground"
            >
                Cancel the pending change to request a different address.
            </p>
        </form>
    </SettingsCard>
</template>
