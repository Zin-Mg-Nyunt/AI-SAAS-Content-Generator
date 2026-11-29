<script setup lang="ts">
import type { Component } from 'vue';

/**
 * The outcome bar at the top of the Output Box (design p11): icon, optional
 * title, the message from the HLD A6 U2 message table and the actions.
 * `alert` is for outcomes the user must notice (Failed, Expired).
 */
defineProps<{
    tone: 'warning' | 'danger' | 'neutral';
    icon: Component;
    title?: string;
    message: string;
    alert?: boolean;
}>();
</script>

<template>
    <div
        class="flex min-w-0 flex-col gap-3 border-b px-4 py-3 sm:flex-row sm:items-start sm:justify-between sm:px-5"
        :class="{
            'border-warning/30 bg-warning-soft': tone === 'warning',
            'border-danger/30 bg-danger-soft': tone === 'danger',
            'border-border bg-muted/50': tone === 'neutral',
        }"
    >
        <div
            class="flex min-w-0 items-start gap-2.5"
            :role="alert ? 'alert' : 'status'"
        >
            <component
                :is="icon"
                class="mt-0.5 size-4 shrink-0"
                :class="{
                    'text-warning': tone === 'warning',
                    'text-danger': tone === 'danger',
                    'text-muted-foreground': tone === 'neutral',
                }"
                aria-hidden="true"
            />
            <div class="min-w-0 text-[13px] leading-5">
                <p v-if="title" class="font-semibold text-foreground">
                    {{ title }}
                </p>
                <p class="text-foreground/90">{{ message }}</p>
            </div>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>
