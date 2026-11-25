<script setup lang="ts">
/** Section heading (HLD A4.4): eyebrow label, H2 title and one-line subtitle, centred. */
defineProps<{
    eyebrow: string;
    title: string;
    subtitle?: string;
    titleId?: string;
}>();
</script>

<template>
    <header
        class="mx-auto flex max-w-2xl flex-col items-center gap-3 text-center"
    >
        <p class="text-xs font-semibold tracking-wider text-link uppercase">
            {{ eyebrow }}
        </p>
        <h2
            :id="titleId"
            class="text-2xl leading-8 font-semibold tracking-tight sm:text-3xl"
        >
            {{ title }}
        </h2>
        <p v-if="subtitle" class="text-base text-muted-foreground">
            {{ subtitle }}
        </p>
    </header>
</template>
