<script setup lang="ts">
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import { Button } from '@/components/ui/button';
import { useAdminSettingsActions } from '@/composables/actions/adminSettings';
import { useSettingsForm } from '@/composables/useSettingsForm';

const props = defineProps<{ enabled: boolean }>();
const emit = defineEmits<{ dirty: [value: boolean] }>();

const actions = useAdminSettingsActions();
const form = useSettingsForm({
    initial: { enabled: props.enabled },
    validate: () => ({}),
    save: (fields) => actions.saveRegistration(fields.enabled),
    onDirty: (value) => emit('dirty', value),
});
const { fields, saving, dirty, submit } = form;
</script>

<template>
    <form novalidate @submit.prevent="submit">
        <SettingsCard
            title="Registration"
            description="Who can create a new account."
        >
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm font-medium">Allow new registrations</p>
                    <p class="mt-0.5 text-[13px] text-muted-foreground">
                        When off, Register and new Google sign-ups show
                        "Registration is currently closed". Existing users can
                        still log in.
                    </p>
                </div>
                <ActiveSwitch
                    v-model="fields.enabled"
                    label="Allow new registrations"
                />
            </div>
            <template #footer>
                <Button type="submit" :disabled="!dirty || saving">
                    Save
                </Button>
            </template>
        </SettingsCard>
    </form>
</template>
