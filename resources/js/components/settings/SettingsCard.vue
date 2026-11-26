<script setup lang="ts">
/** Settings tab panel: title, description, body and an optional footer (design p6–p16). */
defineProps<{
    title: string;
    description: string;
}>();
</script>

<template>
    <section class="min-w-0 rounded-lg border border-border bg-card shadow-xs">
        <header class="border-b border-border px-5 py-4">
            <h2 class="text-base font-semibold">{{ title }}</h2>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ description }}
            </p>
        </header>
        <div class="flex flex-col gap-4 p-5">
            <slot />
        </div>
        <footer
            v-if="$slots.footer"
            class="flex justify-end gap-2 border-t border-border px-5 py-3"
        >
            <slot name="footer" />
        </footer>
    </section>
</template>
