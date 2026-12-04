<script setup lang="ts">
import FieldError from '@/components/FieldError.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAdminSettingsActions } from '@/composables/actions/adminSettings';
import { useSettingsForm } from '@/composables/useSettingsForm';
import type { CreditFields } from '@/lib/adminSettings';
import { validateCredits } from '@/lib/adminSettings';

const props = defineProps<{
    credits: { signup_bonus: number; generation_cost: number };
}>();
const emit = defineEmits<{ dirty: [value: boolean] }>();

const actions = useAdminSettingsActions();
const form = useSettingsForm<CreditFields>({
    initial: {
        signup_bonus: String(props.credits.signup_bonus),
        generation_cost: String(props.credits.generation_cost),
    },
    validate: validateCredits,
    save: (fields) => actions.saveCredits(fields),
    onDirty: (value) => emit('dirty', value),
});
const { fields, errors, saving, dirty, submit } = form;
</script>

<template>
    <form novalidate @submit.prevent="submit">
        <SettingsCard
            title="Credits"
            description="Changes affect future operations only."
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <Label for="signup-bonus">Signup bonus</Label>
                    <Input
                        id="signup-bonus"
                        v-model="fields.signup_bonus"
                        inputmode="numeric"
                        :aria-invalid="Boolean(errors.signup_bonus)"
                        aria-describedby="signup-bonus-error"
                    />
                    <p class="text-xs text-muted-foreground">
                        For accounts verified from now on. Once per email.
                    </p>
                    <FieldError
                        id="signup-bonus-error"
                        :message="errors.signup_bonus"
                    />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="generation-cost">Generation cost</Label>
                    <Input
                        id="generation-cost"
                        v-model="fields.generation_cost"
                        inputmode="numeric"
                        :aria-invalid="Boolean(errors.generation_cost)"
                        aria-describedby="generation-cost-error"
                    />
                    <p class="text-xs text-muted-foreground">
                        Credits per completed generation. Queued requests keep
                        their reserved cost.
                    </p>
                    <FieldError
                        id="generation-cost-error"
                        :message="errors.generation_cost"
                    />
                </div>
            </div>
            <template #footer>
                <Button type="submit" :disabled="!dirty || saving">
                    Save
                </Button>
            </template>
        </SettingsCard>
    </form>
</template>
