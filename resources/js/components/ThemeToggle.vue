<script setup lang="ts">
/**
 * Light/dark theme toggle.
 *
 * Both icons are always rendered and the visible one is picked with the
 * `dark:` variant (driven by the `dark` class on <html>, set before first
 * paint). The server cannot know the browser theme, so choosing the icon or
 * label from `resolvedAppearance` would make the SSR markup differ from the
 * client and cause a hydration mismatch. The label is fixed for the same
 * reason; the current theme is only read at click time, in the browser.
 */
import { Moon, Sun } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';

const { resolvedAppearance, updateAppearance } = useAppearance();

function toggleTheme(): void {
    updateAppearance(resolvedAppearance.value === 'dark' ? 'light' : 'dark');
}
</script>

<template>
    <Button
        variant="ghost"
        size="icon"
        aria-label="Toggle dark mode"
        title="Toggle dark mode"
        @click="toggleTheme"
    >
        <Sun class="hidden size-4 dark:block" aria-hidden="true" />
        <Moon class="block size-4 dark:hidden" aria-hidden="true" />
    </Button>
</template>
