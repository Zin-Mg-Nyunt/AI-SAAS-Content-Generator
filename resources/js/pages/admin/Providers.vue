<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import ProviderConfiguration from '@/components/admin/ProviderConfiguration.vue';
import ProviderMonitoringTab from '@/components/admin/ProviderMonitoringTab.vue';
import ProviderOverview from '@/components/admin/ProviderOverview.vue';
import PageHeader from '@/components/PageHeader.vue';
import { useAdminPolling } from '@/composables/useAdminPolling';
import type { AdminProvidersPageProps, ProviderTab } from '@/types';

/** AI Providers (HLD A7 row 7): Overview, Configuration and Monitoring. */
defineOptions({
    layout: { title: 'AI Providers' },
});

const props = defineProps<AdminProvidersPageProps>();

const now = ref<Date | null>(null);
onMounted(() => (now.value = new Date()));

function visit(query: Record<string, string>): void {
    router.get(window.location.pathname, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const showTab = (tab: ProviderTab) => visit(tab === 'overview' ? {} : { tab });

function monitor(change: {
    range?: string;
    model?: string;
    per?: string;
}): void {
    visit({
        tab: 'monitoring',
        range: props.monitoring.range,
        model: String(props.monitoring.model_id),
        ...(props.monitoring.unit === 'week' ? { per: 'week' } : {}),
        ...change,
    });
}

// The Overview reads stored health every 15 s while visible (B5.5).
useAdminPolling(() => {
    if (props.tab === 'overview') {
        router.reload({
            only: ['health', 'queue'],
            onSuccess: () => (now.value = new Date()),
        });
    }
});
</script>

<template>
    <Head title="AI Providers" />

    <PageHeader
        title="AI Providers"
        description="Gemini only at launch. Exactly one AI call per generation, no fallback. Health comes from real traffic and admin tests, never from the provider's own status."
    />

    <nav
        aria-label="Sections"
        class="flex shrink-0 gap-1 overflow-x-auto overflow-y-hidden border-b border-border"
    >
        <button
            v-for="item in [
                { value: 'overview' as const, label: 'Overview' },
                { value: 'configuration' as const, label: 'Configuration' },
                { value: 'monitoring' as const, label: 'Monitoring' },
            ]"
            :key="item.value"
            type="button"
            class="-mb-px shrink-0 border-b-2 px-3 py-2 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
            :class="
                tab === item.value
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="tab === item.value ? 'page' : undefined"
            @click="showTab(item.value)"
        >
            {{ item.label }}
        </button>
    </nav>

    <ProviderOverview
        v-if="tab === 'overview'"
        :models="models"
        :health="health"
        :queue="queue"
        :now="now"
    />
    <ProviderConfiguration
        v-else-if="tab === 'configuration'"
        :providers="providers"
        :models="models"
        :available-models="availableModels"
        :health="health"
        :attempts="attempts"
        :limits="limits"
        :local="now !== null"
    />
    <ProviderMonitoringTab
        v-else
        :monitoring="monitoring"
        :models="models"
        :health="health"
        :queue="queue"
        :local="now !== null"
        @change="monitor"
        @refresh="router.reload()"
    />
</template>
