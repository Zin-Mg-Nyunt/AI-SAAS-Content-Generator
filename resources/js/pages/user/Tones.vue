<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import PageHeader from '@/components/PageHeader.vue';
import MyTonesList from '@/components/tones/MyTonesList.vue';
import SystemToneCards from '@/components/tones/SystemToneCards.vue';
import type { CustomTone, TonesPageProps } from '@/types';

/**
 * My Tones (HLD A6 U4). A4.1: system tones and the user's tone list; the
 * Create / Edit / Delete dialogs arrive in A4.2.
 */
defineOptions({
    layout: { title: 'My Tones' },
});

const props = defineProps<TonesPageProps>();

/** Placeholder until the A4.2 dialogs exist. */
function notYet(action: string, tone?: CustomTone): void {
    toast.info(
        `${action}${tone ? ` "${tone.name}"` : ''}: the dialog arrives in A4.2.`,
    );
}
</script>

<template>
    <Head title="My Tones" />

    <PageHeader
        title="Tones"
        description="Pick a system tone, or teach your own with a sample of your writing. Tones work with every template."
    />

    <SystemToneCards :tones="props.systemTones" />

    <MyTonesList
        :tones="props.customTones"
        :max-tones="props.limits.maxTones"
        @create="notYet('Create tone')"
        @edit="(tone) => notYet('Edit', tone)"
        @delete="(tone) => notYet('Delete', tone)"
    />
</template>
