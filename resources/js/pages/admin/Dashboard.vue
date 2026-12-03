<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Activity,
    CircleCheck,
    Coins,
    Hourglass,
    UserCheck,
    UserX,
    Users,
    Wallet,
} from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import DashboardFilters from '@/components/admin/DashboardFilters.vue';
import ProviderHealth from '@/components/admin/ProviderHealth.vue';
import RecentPanels from '@/components/admin/RecentPanels.vue';
import UsageChart from '@/components/admin/UsageChart.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import { useAdminPolling } from '@/composables/useAdminPolling';
import { DASHBOARD_RANGES, bucketLabel } from '@/lib/adminDashboard';
import { formatUsd } from '@/lib/money';
import type { AdminDashboardPageProps, DashboardRange } from '@/types';

/**
 * Admin Dashboard (HLD A7): a read-only overview from stored data. The date
 * filter drives the range widgets; every 15 s only `ops` is reloaded (paused
 * while the tab is hidden); Refresh reloads everything. It never calls an AI
 * provider and never shows prompts or generated text (G-9).
 */
defineOptions({
    layout: { title: 'Dashboard' },
});

const props = defineProps<AdminDashboardPageProps>();

/** The admin's clock, set after mount and at each reload. */
const now = ref<Date | null>(null);
const refreshing = ref(false);

function touch(): void {
    now.value = new Date();
}

onMounted(touch);

const updatedAt = computed(
    () => now.value?.toLocaleTimeString('en-GB', { hour12: false }) ?? null,
);

useAdminPolling(() => {
    router.reload({ only: ['ops'], onSuccess: touch });
});

function refresh(): void {
    refreshing.value = true;
    router.reload({
        onSuccess: touch,
        onFinish: () => (refreshing.value = false),
    });
}

function changeRange(query: {
    range: DashboardRange;
    from?: string;
    to?: string;
}): void {
    router.get(window.location.pathname, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onSuccess: touch,
    });
}

const rangeLabel = computed(() => {
    if (props.filters.range !== 'custom') {
        return DASHBOARD_RANGES.find(
            (option) => option.value === props.filters.range,
        )!.label;
    }

    return `${bucketLabel(props.filters.from, 'day')} – ${bucketLabel(props.filters.to, 'day')}`;
});
</script>

<template>
    <Head title="Admin dashboard" />

    <PageHeader
        title="Dashboard"
        description="System overview from stored data. Live widgets refresh every 15 s while this tab is visible."
    />

    <DashboardFilters
        :filters="filters"
        :updated-at="updatedAt"
        :refreshing="refreshing"
        @change="changeRange"
        @refresh="refresh"
    />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <StatCard label="Total Users" :value="stats.total_users" :icon="Users">
            <p class="text-xs text-success">
                +{{ stats.new_users.toLocaleString() }} new in range
            </p>
        </StatCard>
        <StatCard
            label="Active Users"
            :value="stats.active_users"
            :icon="UserCheck"
            helper="Not suspended"
        />
        <StatCard
            label="Suspended Users"
            :value="stats.suspended_users"
            :icon="UserX"
            helper="Temporary or permanent"
        />
        <StatCard
            label="Total Generations"
            :value="stats.generations.completed"
            :icon="CircleCheck"
            :helper="`Completed · ${stats.generations.incomplete.toLocaleString()} incomplete · ${stats.generations.failed.toLocaleString()} failed`"
        />
        <StatCard
            label="Total Credits Sold"
            :value="stats.credits_sold"
            :icon="Coins"
            helper="From Paid purchases"
        />
        <StatCard
            label="Total Revenue (USD)"
            :value="formatUsd(stats.revenue_cents)"
            :icon="Wallet"
            helper="Paid payments only"
        />
    </div>

    <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-4">
        <ProviderHealth class="lg:col-span-2" :tiles="ops.health" :now="now" />
        <StatCard
            label="Active Generation Requests"
            :value="ops.active_generations"
            :icon="Activity"
            helper="Processing now · live"
        />
        <StatCard
            label="Queue Length"
            :value="ops.queue_length"
            :icon="Hourglass"
            helper="Waiting for a model slot · live"
        />
    </div>

    <UsageChart :series="usage" :range-label="rangeLabel" />

    <RecentPanels :payments="payments" :ops="ops" :now="now" />
</template>
