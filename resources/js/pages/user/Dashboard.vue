<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { WandSparkles } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import NavButton from '@/components/NavButton.vue';
import PageHeader from '@/components/PageHeader.vue';
import { firstName, greetingFor } from '@/lib/dashboard';
import type { DashboardPageProps } from '@/types';

/**
 * User dashboard (HLD A6 U1). A3.1 frame: greeting and header action; stat cards,
 * quick actions, recent content and Quick Generate follow in A3.2–A3.3.
 */
defineOptions({
    layout: { title: 'Dashboard' },
});

const props = defineProps<DashboardPageProps>();

const page = usePage();

/**
 * The visitor's local hour, set after mount. SSR and the first client render use a
 * neutral "Welcome back" so the server clock never causes a hydration mismatch.
 */
const hour = ref<number | null>(null);

onMounted(() => {
    hour.value = new Date().getHours();
});

const greeting = computed(() => {
    const name = firstName(page.props.auth.user?.name ?? '');
    const salutation =
        hour.value === null ? 'Welcome back' : greetingFor(hour.value);

    return `${salutation}${name ? `, ${name}` : ''}`;
});
</script>

<template>
    <Head title="Dashboard" />

    <PageHeader
        :title="greeting"
        description="Pick up where you left off, or start something new."
    >
        <template #actions>
            <NavButton href="/generate">
                <WandSparkles class="size-4" />
                Generate content
            </NavButton>
        </template>
    </PageHeader>

    <p class="text-sm text-muted-foreground">
        {{ props.stats.available_credits }} available ·
        {{ props.recentContent.length }} recent items — content arrives in
        A3.2–A3.3.
    </p>
</template>
