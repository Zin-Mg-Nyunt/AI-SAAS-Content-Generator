<script setup lang="ts">
import { Info, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import FieldError from '@/components/FieldError.vue';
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
import { useAdminUserActions } from '@/composables/actions/adminUsers';
import type {
    Adjustment,
    SuspensionDuration,
    UserChange,
    UserDialogAction,
} from '@/lib/adminUsers';
import {
    SUSPENSION_DURATIONS,
    adjustmentPreview,
    suspendButtonLabel,
    suspensionEnd,
} from '@/lib/adminUsers';
import { detailDate } from '@/lib/contentHistory';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { AdminUserRow } from '@/types';

/**
 * Suspend, unsuspend, adjust credits and delete (HLD A7, B5.3–B5.4, design
 * p8–p11, p17). Every change needs a reason.
 */
const props = defineProps<{
    target: { user: AdminUserRow; action: UserDialogAction } | null;
}>();

const emit = defineEmits<{
    close: [];
    applied: [id: number, change: UserChange];
}>();

const actions = useAdminUserActions();

const reason = ref('');
const duration = ref<SuspensionDuration>('7');
const custom = ref('');
const direction = ref<Adjustment>('add');
const credits = ref('');
const confirmation = ref('');
const submitted = ref(false);
const saving = ref(false);

watch(
    () => props.target,
    (target) => {
        if (target) {
            reason.value = '';
            duration.value = '7';
            custom.value = '';
            direction.value = 'add';
            credits.value = '';
            confirmation.value = '';
            submitted.value = false;
        }
    },
);

const user = computed(() => props.target?.user ?? null);
const action = computed(() => props.target?.action ?? null);

const end = computed(() =>
    suspensionEnd(duration.value, custom.value, new Date()),
);
const endError = computed(() => {
    if (duration.value !== 'custom' || !submitted.value) {
        return undefined;
    }

    return end.value === null || end.value.getTime() <= Date.now()
        ? 'Choose a date and time in the future.'
        : undefined;
});

const preview = computed(() =>
    adjustmentPreview(
        direction.value,
        credits.value,
        user.value?.available_credits ?? 0,
    ),
);
const creditsError = computed(
    () =>
        preview.value.error ??
        (submitted.value && preview.value.amount === null
            ? 'Enter the number of credits.'
            : undefined),
);

const reasonError = computed(() =>
    submitted.value && reason.value.trim() === ''
        ? 'A reason is required.'
        : undefined,
);

const title = computed(() => {
    const name = user.value?.name ?? '';

    switch (action.value) {
        case 'suspend':
            return `Suspend ${name}?`;
        case 'unsuspend':
            return `Unsuspend ${name}?`;
        case 'delete':
            return `Delete ${name}'s account?`;
        default:
            return 'Adjust credits';
    }
});

const description = computed(() => {
    const current = user.value;

    if (!current) {
        return '';
    }

    switch (action.value) {
        case 'suspend':
            return "They're signed out at once and can't log in until the suspension ends. Credits and content are kept.";
        case 'unsuspend':
            return `${current.suspended_until ? `Suspended until ${detailDate(current.suspended_until, true)}.` : 'Suspended permanently.'} They can log in again immediately.`;
        case 'delete':
            return `Content, tones and sign-in methods are deleted permanently. Ledger and payment records are kept as "Deleted user #${current.id}".`;
        default:
            return `${current.name} · available ${current.available_credits}`;
    }
});

const submitLabel = computed(() => {
    switch (action.value) {
        case 'suspend':
            return suspendButtonLabel(duration.value);
        case 'unsuspend':
            return 'Unsuspend';
        case 'delete':
            return 'Delete account';
        default:
            return 'Apply adjustment';
    }
});

const blocked = computed(
    () =>
        saving.value ||
        (action.value === 'delete' && confirmation.value !== 'DELETE') ||
        (action.value === 'credits' && preview.value.error !== null),
);

async function submit(): Promise<void> {
    const current = props.target;
    submitted.value = true;

    if (!current || blocked.value || reasonError.value || endError.value) {
        return;
    }

    const text = reason.value.trim();
    let change: UserChange;
    saving.value = true;
    let result;

    if (current.action === 'suspend') {
        const until = end.value?.toISOString() ?? null;
        change = { action: 'suspend', until };
        result = await actions.suspend(current.user.id, {
            until,
            reason: text,
        });
    } else if (current.action === 'unsuspend') {
        change = { action: 'unsuspend' };
        result = await actions.unsuspend(current.user.id, text);
    } else if (current.action === 'delete') {
        change = { action: 'delete' };
        result = await actions.remove(current.user.id, text);
    } else {
        const amount = preview.value.amount;

        if (amount === null) {
            saving.value = false;

            return;
        }

        change = { action: 'credits', amount };
        result = await actions.adjustCredits(current.user.id, {
            amount,
            reason: text,
        });
    }

    saving.value = false;

    if (!result.ok) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    toast.success(result.message);
    emit('applied', current.user.id, change);
    emit('close');
}

const chip =
    'rounded-full border px-3 py-1.5 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <Dialog
        :open="target !== null"
        @update:open="(open: boolean) => !open && !saving && emit('close')"
    >
        <DialogContent
            class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-md"
            :show-close-button="false"
        >
            <form class="flex min-w-0 flex-col gap-4" @submit.prevent="submit">
                <DialogHeader class="flex-row items-start gap-3 text-left">
                    <span
                        v-if="action === 'delete'"
                        class="flex size-9 shrink-0 items-center justify-center rounded-md bg-danger-soft text-danger"
                        aria-hidden="true"
                    >
                        <TriangleAlert class="size-4" />
                    </span>
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <DialogTitle class="break-words">{{
                            title
                        }}</DialogTitle>
                        <DialogDescription class="break-words">
                            {{ description }}
                        </DialogDescription>
                    </div>
                </DialogHeader>

                <p
                    v-if="action === 'delete' && user"
                    class="rounded-md bg-danger-soft p-3 text-[13px] text-danger"
                >
                    <strong
                        >{{ user.available_credits }} credits will be
                        forfeited.</strong
                    >
                    All remaining credits, including purchased credits, are
                    permanently lost and not refunded.
                </p>

                <div v-if="action === 'suspend'" class="flex flex-col gap-1.5">
                    <span class="text-sm font-medium">Duration</span>
                    <div
                        class="flex flex-wrap gap-1.5"
                        role="group"
                        aria-label="Duration"
                    >
                        <button
                            v-for="option in SUSPENSION_DURATIONS"
                            :key="option.value"
                            type="button"
                            :class="[
                                chip,
                                duration === option.value
                                    ? 'border-primary bg-accent text-accent-foreground'
                                    : 'border-border hover:bg-accent/50',
                            ]"
                            :aria-pressed="duration === option.value"
                            @click="duration = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <Input
                        v-if="duration === 'custom'"
                        v-model="custom"
                        type="datetime-local"
                        aria-label="Suspension end"
                    />
                    <p v-if="end" class="text-xs text-muted-foreground">
                        Ends {{ detailDate(end.toISOString(), true) }} (your
                        time)
                    </p>
                    <FieldError id="suspend-end-error" :message="endError" />
                </div>

                <template v-if="action === 'credits'">
                    <div
                        class="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1"
                        role="group"
                        aria-label="Adjustment type"
                    >
                        <button
                            v-for="option in [
                                {
                                    value: 'add' as const,
                                    label: '+ Add · Compensation',
                                },
                                {
                                    value: 'deduct' as const,
                                    label: '− Deduct · Correction',
                                },
                            ]"
                            :key="option.value"
                            type="button"
                            class="rounded-md px-2 py-1.5 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                direction === option.value
                                    ? 'bg-card shadow-xs'
                                    : 'text-muted-foreground'
                            "
                            :aria-pressed="direction === option.value"
                            @click="direction = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="adjust-credits">Credits</Label>
                        <Input
                            id="adjust-credits"
                            v-model="credits"
                            inputmode="numeric"
                            autocomplete="off"
                            :aria-invalid="Boolean(creditsError)"
                            aria-describedby="adjust-credits-error"
                        />
                        <FieldError
                            id="adjust-credits-error"
                            :message="creditsError"
                        />
                    </div>
                </template>

                <div class="flex flex-col gap-1.5">
                    <Label for="user-action-reason">Reason</Label>
                    <textarea
                        id="user-action-reason"
                        v-model="reason"
                        rows="3"
                        class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                        :aria-invalid="Boolean(reasonError)"
                        aria-describedby="user-action-reason-error"
                    />
                    <FieldError
                        id="user-action-reason-error"
                        :message="reasonError"
                    />
                </div>

                <div
                    v-if="action === 'credits' && user"
                    class="flex justify-between rounded-md bg-muted p-3 text-[13px]"
                >
                    <span class="text-muted-foreground">Balance</span>
                    <span class="tabular-nums">
                        {{ user.available_credits }} →
                        <strong
                            :class="
                                preview.error ? 'text-danger' : 'text-success'
                            "
                            >{{
                                preview.after ?? user.available_credits
                            }}</strong
                        >
                    </span>
                </div>

                <p
                    v-if="action === 'suspend'"
                    class="flex gap-2 rounded-md bg-info-soft p-3 text-[13px] text-info"
                >
                    <Info class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                    A queued generation is cancelled and its credit released. A
                    generation already streaming is allowed to finish.
                </p>

                <div v-if="action === 'delete'" class="flex flex-col gap-1.5">
                    <Label for="delete-confirm">Type DELETE to confirm</Label>
                    <Input
                        id="delete-confirm"
                        v-model="confirmation"
                        autocomplete="off"
                    />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="saving"
                        @click="emit('close')"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        :variant="
                            action === 'suspend' || action === 'delete'
                                ? 'destructive'
                                : 'default'
                        "
                        :disabled="blocked"
                    >
                        <Spinner v-if="saving" class="size-4" />
                        {{ submitLabel }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
