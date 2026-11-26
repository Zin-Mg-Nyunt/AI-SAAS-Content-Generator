<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { WandSparkles } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import BonusUnavailableCard from '@/components/dashboard/BonusUnavailableCard.vue';
import DashboardStats from '@/components/dashboard/DashboardStats.vue';
import QuickActions from '@/components/dashboard/QuickActions.vue';
import RecentContent from '@/components/dashboard/RecentContent.vue';
import NavButton from '@/components/NavButton.vue';
import PageHeader from '@/components/PageHeader.vue';
import { firstName, greetingFor } from '@/lib/dashboard';
import type { DashboardPageProps, VerificationFlash } from '@/types';

/**
 * User dashboard (HLD A6 U1): stat cards, Quick Generate (A3.3) with quick
 * actions beside it, and recent content. Shell banners come from the layout.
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

/** One-time verification result (flash data, not kept in history). */
const verification = computed(
    () =>
        (page.flash as { verification?: VerificationFlash }).verification ??
        null,
);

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

    <BonusUnavailableCard v-if="verification === 'bonus-unavailable'" />

    <DashboardStats :stats="props.stats" />

    <!-- Row 2: Quick Generate (2/3) and Quick actions (1/3); stacks below lg. -->
    <div class="grid gap-6 lg:grid-cols-3">
        <section
            aria-labelledby="quick-generate-title"
            class="rounded-lg border border-dashed border-border bg-card p-5 lg:col-span-2"
        >
            <h2 id="quick-generate-title" class="text-[15px] font-semibold">
                Quick Generate
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                The Quick Generate form arrives in A3.3.
            </p>
        </section>
        <QuickActions />
    </div>

    <RecentContent :items="props.recentContent" />
</template>
