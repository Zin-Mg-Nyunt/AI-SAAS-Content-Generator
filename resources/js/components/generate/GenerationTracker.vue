<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { onMounted, onUnmounted, watch } from 'vue';
import {
    generationTracker,
    setGenerationContentOpener,
} from '@/composables/useGenerationTracker';
import { resolveNavTarget } from '@/lib/navigation';

/**
 * Renderless shell part of the app-level generation tracker (HLD C6.3,
 * C6.4): merges the shared `generationTracking` prop on every visit and runs
 * the background status checks while the user is signed in. The tracker
 * itself is tab-wide module state, so navigation never loses it.
 */
const page = usePage();
const tracker = generationTracker();
let disconnect: (() => void) | null = null;

setGenerationContentOpener((contentId) => {
    const target = resolveNavTarget(
        `/content/${contentId}`,
        false,
        page.props.preview?.routes,
    );

    return target.available ? () => router.visit(target.href) : null;
});

watch(
    () => page.props.generationTracking,
    (tracking) => tracker.sync(tracking),
);

onMounted(() => {
    tracker.sync(page.props.generationTracking);
    disconnect = tracker.connect();
});

onUnmounted(() => disconnect?.());
</script>

<template>
    <span class="hidden" aria-hidden="true" />
</template>
