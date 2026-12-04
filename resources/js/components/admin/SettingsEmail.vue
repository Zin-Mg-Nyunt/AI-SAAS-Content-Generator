<script setup lang="ts">
import { CheckCircle2, Send } from '@lucide/vue';
import { ref } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAdminSettingsActions } from '@/composables/actions/adminSettings';
import { useSettingsForm } from '@/composables/useSettingsForm';
import type { EmailFields } from '@/lib/adminSettings';
import { validateEmailSettings } from '@/lib/adminSettings';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { isValidEmail } from '@/lib/validation';
import type { EmailSettings } from '@/types';

/**
 * The sender users see, and Send test email (D-037). The mail server itself is
 * set in the server environment. The test uses the saved sender.
 */
const props = defineProps<{ email: EmailSettings; recipient: string }>();
const emit = defineEmits<{ dirty: [value: boolean] }>();

const actions = useAdminSettingsActions();
const form = useSettingsForm<EmailFields>({
    initial: { ...props.email },
    validate: validateEmailSettings,
    save: (fields) => actions.saveEmail(fields),
    onDirty: (value) => emit('dirty', value),
    saved: () => (configured.value = true),
});
const { fields, errors, saving, dirty, submit } = form;

const configured = ref(props.email.from_address !== '');
const to = ref(props.recipient);
const testError = ref<string>();
const sentMessage = ref<string>();
const sending = ref(false);

async function sendTest(): Promise<void> {
    sentMessage.value = undefined;
    testError.value = isValidEmail(to.value.trim())
        ? undefined
        : 'Enter a valid email address.';

    if (testError.value) {
        return;
    }

    sending.value = true;
    const result = await actions.sendTestEmail(to.value.trim());
    sending.value = false;

    if (!result.ok) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    sentMessage.value = result.message;
}
</script>

<template>
    <SettingsCard
        title="Email"
        description="The sender users see on verification, password and receipt emails."
    >
        <form
            id="email-settings"
            class="grid gap-4 sm:grid-cols-2"
            novalidate
            @submit.prevent="submit"
        >
            <div class="flex flex-col gap-1.5">
                <Label for="sender-name">Sender name</Label>
                <Input
                    id="sender-name"
                    v-model="fields.from_name"
                    :aria-invalid="Boolean(errors.from_name)"
                    aria-describedby="sender-name-error"
                />
                <FieldError
                    id="sender-name-error"
                    :message="errors.from_name"
                />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="sender-address">Sender email address</Label>
                <Input
                    id="sender-address"
                    v-model="fields.from_address"
                    type="email"
                    :aria-invalid="Boolean(errors.from_address)"
                    aria-describedby="sender-address-error"
                />
                <p class="text-xs text-muted-foreground">
                    Your mail provider may need this address or its domain
                    verified.
                </p>
                <FieldError
                    id="sender-address-error"
                    :message="errors.from_address"
                />
            </div>
        </form>

        <div class="flex flex-col gap-2 border-t border-border pt-4">
            <Label for="test-recipient">Send a test email to</Label>
            <div class="flex flex-wrap gap-2">
                <Input
                    id="test-recipient"
                    v-model="to"
                    type="email"
                    class="min-w-0 flex-1 basis-56 sm:max-w-xs"
                    :aria-invalid="Boolean(testError)"
                    aria-describedby="test-recipient-error test-note"
                    @keydown.enter.prevent="sendTest"
                />
                <Button
                    type="button"
                    variant="outline"
                    :disabled="sending || dirty || !configured"
                    @click="sendTest"
                >
                    <Spinner v-if="sending" class="size-4" />
                    <Send v-else class="size-4" />
                    Send test email
                </Button>
            </div>
            <p
                v-if="dirty || !configured"
                id="test-note"
                class="text-xs text-muted-foreground"
            >
                Save the settings first; the test uses the saved ones.
            </p>
            <FieldError id="test-recipient-error" :message="testError" />
            <p
                v-if="sentMessage"
                role="status"
                class="flex items-start gap-2 rounded-md bg-success-soft px-3 py-2 text-[13px] break-words text-success"
            >
                <CheckCircle2 class="mt-0.5 size-4 shrink-0" />
                <span class="min-w-0">{{ sentMessage }}</span>
            </p>
        </div>

        <template #footer>
            <Button
                type="submit"
                form="email-settings"
                :disabled="!dirty || saving"
            >
                Save
            </Button>
        </template>
    </SettingsCard>
</template>
