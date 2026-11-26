<script setup lang="ts">
/** Settings tab panel: title, description, optional header badge, body and optional footer (design p6–p16). */
defineProps<{
    title: string;
    description: string;
}>();
</script>

<template>
    <section class="min-w-0 rounded-lg border border-border bg-card shadow-xs">
        <header
            class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 border-b border-border px-5 py-4 sm:flex-nowrap"
        >
            <div class="min-w-0 sm:flex-1">
                <h2 class="text-base font-semibold">{{ title }}</h2>
                <p class="mt-0.5 text-[13px] text-muted-foreground">
                    {{ description }}
                </p>
            </div>
            <slot name="badge" />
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
