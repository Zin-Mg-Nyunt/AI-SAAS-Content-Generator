<script setup lang="ts">
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';

/**
 * Six-digit authenticator code for the admin 2FA screens: separate, spaced boxes
 * centred in the card (44 px touch targets; 6 px gap on phones so six boxes fit 390 px). Wraps the shared InputOTP without
 * changing it, so other users of ui/input-otp keep their joined style.
 */
const props = defineProps<{
    id: string;
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
}>();

const code = defineModel<string>({ required: true });
</script>

<template>
    <InputOTP
        :id="props.id"
        v-model="code"
        :maxlength="6"
        :disabled="disabled"
        :aria-describedby="describedBy"
        :aria-invalid="invalid ? 'true' : undefined"
        class="justify-center"
    >
        <InputOTPGroup class="gap-1.5 sm:gap-2.5">
            <InputOTPSlot
                v-for="index in 6"
                :key="index"
                :index="index - 1"
                :aria-invalid="invalid ? 'true' : undefined"
                class="size-11 rounded-md border bg-card text-lg font-semibold first:rounded-md last:rounded-md"
            />
        </InputOTPGroup>
    </InputOTP>
</template>
