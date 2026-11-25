<script setup lang="ts">
/**
 * Landing section frame (HLD A4.4): anchor id below the sticky navbar, 96px vertical
 * spacing on desktop and 64px on mobile, alternating base / surface backgrounds.
 * The section is labelled by the heading with id `${id}-title`.
 */
withDefaults(
    defineProps<{
        id: string;
        tone?: 'base' | 'surface';
    }>(),
    { tone: 'base' },
);
</script>

<template>
    <section
        :id="id"
        :aria-labelledby="`${id}-title`"
        class="scroll-mt-16 border-t border-border px-4 py-16 sm:px-6 lg:py-24"
        :class="tone === 'surface' ? 'bg-card' : 'bg-background'"
    >
        <div class="mx-auto flex max-w-300 flex-col gap-10 lg:gap-12">
            <slot />
        </div>
    </section>
</template>
