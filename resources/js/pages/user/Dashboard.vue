<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { WandSparkles } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BonusUnavailableCard from '@/components/dashboard/BonusUnavailableCard.vue';
import DashboardStats from '@/components/dashboard/DashboardStats.vue';
import QuickActions from '@/components/dashboard/QuickActions.vue';
import QuickGenerate from '@/components/dashboard/QuickGenerate.vue';
import RecentContent from '@/components/dashboard/RecentContent.vue';
import NavButton from '@/components/NavButton.vue';
import PageHeader from '@/components/PageHeader.vue';
import { generationTracker } from '@/composables/useGenerationTracker';
import { firstName, greetingFor } from '@/lib/dashboard';
import type { DashboardPageProps, VerificationFlash } from '@/types';

/**
 * User dashboard (HLD A6 U1): stat cards, Quick Generate with quick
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

/**
 * A generation that ended (in Quick Generate or in the background) changes
 * the stats and Recent Content: a partial reload of just those (HLD U1, C6.3).
 */
function refreshOverview(): void {
    router.reload({ only: ['stats', 'recentContent'] });
}

let stopListening: (() => void) | null = null;

onMounted(() => {
    hour.value = new Date().getHours();
    stopListening = generationTracker().onBackgroundEnd(refreshOverview);
});

onBeforeUnmount(() => stopListening?.());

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
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <QuickGenerate
            class="lg:col-span-2"
            :options="props.quickGenerate"
            :stats="props.stats"
            :output-owner="props.outputOwner"
            :owner-content="props.ownerContent"
            @finished="refreshOverview"
        />
        <!-- Keeps its own height when the Quick Generate output makes the row taller. -->
        <QuickActions class="lg:self-start" />
    </div>

    <RecentContent :items="props.recentContent" />
</template>
