<script setup lang="ts">
import { LockKeyhole } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/** Register mode when registration is off or maintenance blocks sign-ups (HLD A5, G-20). */
const emit = defineEmits<{
    goToLogin: [];
}>();
</script>

<template>
    <div
        class="flex flex-col items-center gap-3 rounded-lg border border-border bg-muted px-5 py-8 text-center"
    >
        <span
            class="flex size-10 items-center justify-center rounded-full bg-card text-muted-foreground"
        >
            <LockKeyhole class="size-5" aria-hidden="true" />
        </span>
        <h2 class="text-[15px] font-semibold">
            Registration is currently closed
        </h2>
        <p class="text-sm text-muted-foreground">
            New accounts can't be created right now. If you already have an
            account, you can still log in.
        </p>
        <Button class="mt-1" @click="emit('goToLogin')">Go to log in</Button>
    </div>
</template>
