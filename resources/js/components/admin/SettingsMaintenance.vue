<script setup lang="ts">
import { Wrench } from '@lucide/vue';
import { ref } from 'vue';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import FieldError from '@/components/FieldError.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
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
import { useAdminSettingsActions } from '@/composables/actions/adminSettings';
import { useSettingsForm } from '@/composables/useSettingsForm';
import {
    MAINTENANCE_MESSAGE_MAX,
    maintenanceMessageError,
} from '@/lib/adminSettings';
import type { MaintenanceSettings } from '@/types';

/**
 * Maintenance mode (HLD B5.7, G-20, G-35, G-37). Turning it on asks first and
 * explains the effects; turning it off applies at once.
 */
const props = defineProps<{ maintenance: MaintenanceSettings }>();
const emit = defineEmits<{ dirty: [value: boolean] }>();

const actions = useAdminSettingsActions();
/** The stored mode; only a successful save changes it. */
const enabled = ref(props.maintenance.enabled);
let next = enabled.value;
const confirming = ref(false);

const form = useSettingsForm({
    initial: { message: props.maintenance.message },
    validate: (fields) => {
        const message = maintenanceMessageError(fields.message, next);

        return message ? { message } : {};
    },
    save: (fields) => actions.saveMaintenance(next, fields.message.trim()),
    onDirty: (value) => emit('dirty', value),
});
const { fields, errors, saving, dirty } = form;

async function save(mode: boolean): Promise<void> {
    next = mode;

    if (await form.submit()) {
        enabled.value = mode;
    }

    confirming.value = false;
}

function toggle(): void {
    if (enabled.value) {
        void save(false);

        return;
    }

    // A message problem is shown before the confirmation, not after it.
    const message = maintenanceMessageError(fields.message, true);
    errors.value = message ? { message } : {};
    confirming.value = !message;
}
</script>

<template>
    <SettingsCard
        title="Maintenance"
        description="Pause changes while you work on the site."
    >
        <template #badge>
            <span
                class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                :class="
                    enabled
                        ? 'bg-warning-soft text-warning'
                        : 'bg-muted text-muted-foreground'
                "
            >
                {{ enabled ? 'On' : 'Off' }}
            </span>
        </template>

        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-sm font-medium">Maintenance mode</p>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    Users become read-only; new registrations, generations and
                    purchases stop. Running and already-queued generations
                    finish. Webhooks keep working.
                </p>
            </div>
            <ActiveSwitch
                :model-value="enabled"
                label="Maintenance mode"
                @update:model-value="toggle"
            />
        </div>

        <div class="flex flex-col gap-1.5">
            <div class="flex justify-between gap-2">
                <Label for="maintenance-message">Banner message</Label>
                <span class="text-xs text-muted-foreground tabular-nums">
                    {{ fields.message.length }} / {{ MAINTENANCE_MESSAGE_MAX }}
                </span>
            </div>
            <textarea
                id="maintenance-message"
                v-model="fields.message"
                rows="3"
                class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
                :aria-invalid="Boolean(errors.message)"
                aria-describedby="maintenance-message-error"
            />
            <FieldError
                id="maintenance-message-error"
                :message="errors.message"
            />
        </div>

        <template #footer>
            <div class="flex flex-wrap justify-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="!dirty || saving"
                    @click="save(enabled)"
                >
                    Save message
                </Button>
                <Button type="button" :disabled="saving" @click="toggle">
                    {{
                        enabled
                            ? 'Turn off maintenance'
                            : 'Turn on maintenance…'
                    }}
                </Button>
            </div>
        </template>
    </SettingsCard>

    <Dialog
        :open="confirming"
        @update:open="
            (open: boolean) => !open && !saving && (confirming = false)
        "
    >
        <DialogContent class="sm:max-w-md" :show-close-button="false">
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-md bg-warning-soft text-warning"
                    aria-hidden="true"
                >
                    <Wrench class="size-4" />
                </span>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <DialogTitle>Turn on maintenance mode?</DialogTitle>
                    <DialogDescription>
                        Ordinary users can still log in, view, copy and export,
                        but can't generate, edit, delete content, buy credits or
                        change their profile or tones. New registrations are
                        blocked. Running and already-queued generations finish.
                        You and other admins keep full admin access and can
                        still generate, but can't buy credits.
                    </DialogDescription>
                </div>
            </DialogHeader>
            <DialogFooter>
                <Button
                    variant="outline"
                    :disabled="saving"
                    @click="confirming = false"
                >
                    Cancel
                </Button>
                <Button :disabled="saving" @click="save(true)">Turn on</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
