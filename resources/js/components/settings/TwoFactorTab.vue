<script setup lang="ts">
import { Check, Copy, ShieldCheck } from '@lucide/vue';
import { useClipboard } from '@vueuse/core';
import { computed, nextTick, ref } from 'vue';
import { toast } from 'vue-sonner';
import AuthCodeInput from '@/components/auth/AuthCodeInput.vue';
import FieldError from '@/components/FieldError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useSettingsActions } from '@/composables/actions/settings';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { isCompleteCode } from '@/lib/twoFactor';
import type { TwoFactorStatus } from '@/types';
import RecoveryCodesPanel from './RecoveryCodesPanel.vue';
import SettingsCard from './SettingsCard.vue';

/**
 * Two-Factor tab, admins only (HLD U6, G-22, design p11). 2FA can't be turned
 * off. Regenerating codes and moving to a new device both need a current code.
 */
const props = defineProps<{
    status: TwoFactorStatus;
}>();

type Task = 'regenerate' | 'device';
type Phase = 'confirm' | 'codes' | 'scan';

const settings = useSettingsActions();
const { copy } = useClipboard();

const codesLeft = ref(props.status.recoveryCodesLeft);
const task = ref<Task | null>(null);
const phase = ref<Phase>('confirm');
const code = ref('');
const error = ref<string>();
const busy = ref(false);
const newCodes = ref<string[]>([]);
const setup = ref<{ qrSvg: string; secret: string } | null>(null);
const keyCopied = ref(false);

const canSubmit = computed(() => isCompleteCode(code.value) && !busy.value);

/** Puts the cursor in the code boxes so the code can be typed straight away. */
async function focusCode(): Promise<void> {
    await nextTick();
    document.getElementById('settings-2fa-code')?.focus();
}

function start(next: Task): void {
    task.value = next;
    phase.value = 'confirm';
    code.value = '';
    error.value = undefined;
    void focusCode();
}

function reset(): void {
    task.value = null;
    newCodes.value = [];
    setup.value = null;
    code.value = '';
    error.value = undefined;
}

/** Keep the error visible when the boxes are cleared after a failed attempt. */
function onCodeInput(value: string): void {
    if (value !== '') {
        error.value = undefined;
    }
}

function fail(message: string, fieldError?: string): void {
    error.value = fieldError;
    code.value = '';
    toast.error(message, { duration: ERROR_TOAST_DURATION_MS });
}

async function submit(): Promise<void> {
    if (!canSubmit.value || !task.value) {
        return;
    }

    busy.value = true;

    if (phase.value === 'confirm' && task.value === 'regenerate') {
        const result = await settings.regenerateRecoveryCodes(code.value);
        busy.value = false;

        if (!result.ok || !result.recoveryCodes) {
            fail(result.message, result.ok ? undefined : result.errors?.code);

            return;
        }

        newCodes.value = result.recoveryCodes;
        codesLeft.value = result.recoveryCodes.length;
        phase.value = 'codes';
        toast.success(result.message);

        return;
    }

    if (phase.value === 'confirm') {
        const result = await settings.startNewDevice(code.value);
        busy.value = false;

        if (!result.ok || !result.setup) {
            fail(result.message, result.ok ? undefined : result.errors?.code);

            return;
        }

        setup.value = result.setup;
        code.value = '';
        phase.value = 'scan';
        void focusCode();

        return;
    }

    const result = await settings.confirmNewDevice(code.value);
    busy.value = false;

    if (!result.ok) {
        fail(result.message, result.errors?.code);

        return;
    }

    toast.success(result.message);
    reset();
}

async function copyKey(secret: string): Promise<void> {
    await copy(secret.replace(/\s+/g, ''));
    keyCopied.value = true;
    setTimeout(() => (keyCopied.value = false), 2000);
}
</script>

<template>
    <SettingsCard
        title="Two-factor authentication"
        description="Required for admin accounts and can't be turned off."
    >
        <template #badge>
            <Badge
                variant="secondary"
                class="shrink-0 gap-1 bg-success-soft text-success"
            >
                <ShieldCheck class="size-3" aria-hidden="true" />
                Enabled (required for admins)
            </Badge>
        </template>

        <div class="flex flex-col divide-y divide-border">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium">Recovery codes</p>
                    <p class="text-[13px] text-muted-foreground">
                        {{ codesLeft }} of
                        {{ status.recoveryCodesTotal }} unused. Regenerating
                        replaces all codes.
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="task !== null"
                    @click="start('regenerate')"
                >
                    Regenerate codes
                </Button>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 pt-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium">Authenticator device</p>
                    <p class="text-[13px] text-muted-foreground">
                        Move 2FA to a new phone.
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="task !== null"
                    @click="start('device')"
                >
                    Set up a new device
                </Button>
            </div>
        </div>

        <RecoveryCodesPanel
            v-if="phase === 'codes' && task"
            :codes="newCodes"
            @done="reset"
        />

        <form
            v-else-if="task"
            class="flex flex-col items-center gap-3 rounded-md bg-muted/60 p-4 text-center"
            novalidate
            @submit.prevent="submit"
        >
            <template v-if="phase === 'scan' && setup">
                <p class="text-sm font-medium">
                    Scan this code with the new device
                </p>
                <!-- eslint-disable-next-line vue/no-v-html -- server-generated QR SVG (A2 pattern) -->
                <div
                    class="size-36 rounded-md bg-white p-2"
                    role="img"
                    aria-label="QR code for your authenticator app"
                    v-html="setup.qrSvg"
                />
                <p class="text-xs text-muted-foreground">Or enter this key:</p>
                <div class="flex items-center gap-2">
                    <code class="rounded bg-card px-2 py-1 font-mono text-sm">{{
                        setup.secret
                    }}</code>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-8"
                        :aria-label="keyCopied ? 'Key copied' : 'Copy key'"
                        @click="copyKey(setup.secret)"
                    >
                        <Check v-if="keyCopied" class="size-4" />
                        <Copy v-else class="size-4" />
                    </Button>
                </div>
                <label for="settings-2fa-code" class="text-sm font-medium">
                    Enter the 6-digit code from the new device
                </label>
            </template>
            <label v-else for="settings-2fa-code" class="text-sm font-medium">
                Confirm with a current code to continue
            </label>

            <AuthCodeInput
                id="settings-2fa-code"
                v-model="code"
                :disabled="busy"
                :invalid="Boolean(error)"
                described-by="settings-2fa-error"
                @update:model-value="onCodeInput"
            />
            <FieldError id="settings-2fa-error" :message="error" />

            <div class="flex gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    :disabled="busy"
                    @click="reset"
                >
                    Cancel
                </Button>
                <Button type="submit" size="sm" :disabled="!canSubmit">
                    <Spinner v-if="busy" class="size-3.5" />
                    {{ phase === 'scan' ? 'Confirm new device' : 'Continue' }}
                </Button>
            </div>
        </form>
    </SettingsCard>
</template>
