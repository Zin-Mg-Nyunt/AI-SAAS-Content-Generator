<script setup lang="ts">
import { CircleCheck } from '@lucide/vue';
import NavButton from '@/components/NavButton.vue';

/**
 * Shown once after verification when the signup bonus was not granted
 * (HLD B1.1, design p3): the email is verified, but credits must be bought.
 */
</script>

<template>
    <div
        role="status"
        class="flex flex-col gap-3 rounded-lg border border-info/20 bg-info-soft px-5 py-4 sm:flex-row sm:items-center sm:justify-between"
    >
        <p class="flex items-start gap-2.5 text-sm">
            <CircleCheck
                class="mt-0.5 size-4 shrink-0 text-success"
                aria-hidden="true"
            />
            <span>
                <strong class="font-semibold">Email verified.</strong>
                The signup bonus isn't available for this email address. Buy a
                credit pack to start generating.
            </span>
        </p>
        <NavButton
            href="/billing"
            variant="outline"
            size="sm"
            class="shrink-0 bg-card"
        >
            View packages
        </NavButton>
    </div>
</template>
