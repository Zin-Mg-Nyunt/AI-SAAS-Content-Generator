<script setup lang="ts">
import { RefreshCw } from '@lucide/vue';
import { computed } from 'vue';
import RequestsChart from '@/components/admin/RequestsChart.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { MONITORING_RANGES, percent, seconds, shortId } from '@/lib/adminOps';
import { detailDate } from '@/lib/contentHistory';
import type { AdminProvidersPageProps } from '@/types';

/**
 * AI Providers → Monitoring (HLD A7, B5.5): only what this app measures from
 * real attempts and admin tests. Metadata only (G-9).
 */
const props = defineProps<
    Pick<
        AdminProvidersPageProps,
        'monitoring' | 'models' | 'health' | 'queue'
    > & { local: boolean }
>();

const emit = defineEmits<{
    change: [query: { range?: string; model?: string; per?: string }];
    refresh: [];
}>();

const model = computed(() =>
    props.models.find((m) => m.id === props.monitoring.model_id),
);
const health = computed(() =>
    props.health.find((h) => h.model_id === props.monitoring.model_id),
);
const when = (iso: string | null) =>
    iso === null ? '—' : detailDate(iso, props.local);

const facts = computed(() => {
    const h = health.value;
    const m = model.value;

    return h && m
        ? [
              { term: 'Observed since', value: when(h.since) },
              { term: 'Last success', value: when(h.last_success_at) },
              { term: 'Last failure', value: when(h.last_failure_at) },
              {
                  term: 'Cooldown ends',
                  value: when(h.cooldown_until),
              },
              {
                  term: 'Active / max',
                  value: `${h.active_requests} / ${m.max_concurrency}`,
              },
              {
                  term: 'This minute / RPM',
                  value: `${h.requests_this_minute} / ${m.rpm_limit ?? '—'}`,
              },
              {
                  term: 'Today / RPD',
                  value: `${h.requests_today} / ${m.rpd_limit ?? '—'}`,
              },
              { term: 'Queue', value: `${props.queue.length} waiting` },
          ]
        : [];
});

const totalFailures = computed(() =>
    props.monitoring.failures.reduce((sum, f) => sum + f.count, 0),
);
const share = (count: number) =>
    percent(props.monitoring.attempts ? count / props.monitoring.attempts : 0);

const unitName = computed(
    () =>
        ({ minute: '5 minutes', hour: 'hour', day: 'day', week: 'week' })[
            props.monitoring.unit
        ],
);

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
const cell = 'px-3 py-2.5';
const card = 'rounded-lg border border-border bg-card p-4 shadow-xs';
</script>

<template>
    <div class="flex flex-wrap items-center gap-3">
        <div
            class="flex gap-1 rounded-lg bg-muted p-1"
            role="group"
            aria-label="Range"
        >
            <button
                v-for="option in MONITORING_RANGES"
                :key="option.value"
                type="button"
                class="h-8 rounded-md px-3 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="
                    monitoring.range === option.value
                        ? 'bg-card shadow-xs'
                        : 'text-muted-foreground'
                "
                :aria-pressed="monitoring.range === option.value"
                @click="emit('change', { range: option.value })"
            >
                {{ option.label }}
            </button>
        </div>
        <Select
            :model-value="String(monitoring.model_id)"
            @update:model-value="
                (value) => emit('change', { model: String(value) })
            "
        >
            <SelectTrigger class="w-full sm:w-64" aria-label="Model">
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem
                    v-for="item in models"
                    :key="item.id"
                    :value="String(item.id)"
                    >{{ item.model_id }}</SelectItem
                >
            </SelectContent>
        </Select>
        <Button
            v-if="monitoring.range === '30d'"
            variant="outline"
            @click="
                emit('change', {
                    per: monitoring.unit === 'week' ? 'day' : 'week',
                })
            "
        >
            {{ monitoring.unit === 'week' ? 'Show per day' : 'Show per week' }}
        </Button>
        <Button variant="outline" @click="emit('refresh')">
            <RefreshCw class="size-4" />Refresh
        </Button>
    </div>

    <section :class="card" aria-label="Model status">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <h2 class="font-mono text-sm font-semibold">
                {{ model?.model_id }}
            </h2>
            <StatusBadge
                v-if="health"
                domain="health"
                :status="health.status"
            />
        </div>
        <dl class="grid grid-cols-2 gap-3 text-[13px] lg:grid-cols-4">
            <div v-for="fact in facts" :key="fact.term" class="min-w-0">
                <dt class="text-xs text-muted-foreground">{{ fact.term }}</dt>
                <dd class="font-semibold">{{ fact.value }}</dd>
            </div>
        </dl>
    </section>

    <section :class="card" aria-label="Requests">
        <h2 class="mb-3 text-[15px] font-semibold">
            Requests per {{ unitName }}
        </h2>
        <RequestsChart :buckets="monitoring.buckets" :unit="monitoring.unit" />
    </section>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <section :class="card" aria-label="First-token latency">
            <h2 class="text-[13px] text-muted-foreground">
                First-token latency
            </h2>
            <p class="text-xl font-semibold">
                {{ seconds(monitoring.first_token_ms.median) }}
                <span class="text-xs font-normal text-muted-foreground"
                    >median</span
                >
            </p>
            <p class="text-xl font-semibold">
                {{ seconds(monitoring.first_token_ms.p95) }}
                <span class="text-xs font-normal text-muted-foreground"
                    >P95</span
                >
            </p>
        </section>
        <section :class="card" aria-label="Total generation time">
            <h2 class="text-[13px] text-muted-foreground">
                Total generation time
            </h2>
            <p class="text-xl font-semibold">
                {{ seconds(monitoring.total_ms.average) }}
                <span class="text-xs font-normal text-muted-foreground"
                    >average</span
                >
            </p>
            <p class="text-xl font-semibold">
                {{ seconds(monitoring.total_ms.p95) }}
                <span class="text-xs font-normal text-muted-foreground"
                    >P95</span
                >
            </p>
        </section>
        <section :class="card" aria-label="Outcomes">
            <h2 class="text-[13px] text-muted-foreground">Outcomes</h2>
            <p class="text-xl font-semibold">
                {{ percent(monitoring.success_rate) }}
                <span class="text-xs font-normal text-muted-foreground"
                    >success</span
                >
            </p>
            <p class="text-xl font-semibold">
                {{ monitoring.attempts ? share(totalFailures) : '—' }}
                <span class="text-xs font-normal text-muted-foreground"
                    >failed or rate-limited</span
                >
            </p>
            <p class="text-xs text-muted-foreground">
                {{ monitoring.attempts.toLocaleString('en-US') }} attempts
            </p>
        </section>
    </div>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <section
            aria-label="Failures by error class"
            class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
        >
            <h2 class="border-b border-border p-4 text-[15px] font-semibold">
                Failures by error class
            </h2>
            <table class="w-full text-left text-[13px]">
                <thead class="bg-muted/60">
                    <tr>
                        <th :class="heading">Error class</th>
                        <th :class="[heading, 'text-right']">Count</th>
                        <th :class="[heading, 'text-right']">Share</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr
                        v-for="row in monitoring.failures"
                        :key="row.error_class"
                    >
                        <td :class="[cell, 'font-mono text-xs']">
                            {{ row.error_class }}
                        </td>
                        <td :class="[cell, 'text-right tabular-nums']">
                            {{ row.count }}
                        </td>
                        <td :class="[cell, 'text-right tabular-nums']">
                            {{ share(row.count) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section
            aria-label="Cooldown history"
            class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
        >
            <h2 class="border-b border-border p-4 text-[15px] font-semibold">
                Cooldown history
            </h2>
            <p
                v-if="monitoring.cooldowns.length === 0"
                class="p-6 text-center text-[13px] text-muted-foreground"
            >
                No cooldowns.
            </p>
            <div v-else class="relative overflow-x-auto">
                <table class="w-full min-w-md text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">Start</th>
                            <th :class="heading">End</th>
                            <th :class="heading">Reason</th>
                            <th :class="heading">Recovered by</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in monitoring.cooldowns" :key="row.id">
                            <td :class="cell">{{ when(row.started_at) }}</td>
                            <td :class="cell">{{ when(row.ends_at) }}</td>
                            <td :class="cell">{{ row.reason }}</td>
                            <td :class="cell">{{ row.recovered_by ?? '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section
        aria-label="Error history"
        class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
    >
        <div class="border-b border-border p-4">
            <h2 class="text-[15px] font-semibold">Error history</h2>
            <p class="text-xs text-muted-foreground">
                Messages are truncated and stripped of request and response
                bodies.
            </p>
        </div>
        <p
            v-if="monitoring.errors.length === 0"
            class="p-6 text-center text-[13px] text-muted-foreground"
        >
            No errors.
        </p>
        <div v-else class="relative overflow-x-auto">
            <table class="w-full min-w-3xl text-left text-[13px]">
                <thead class="bg-muted/60">
                    <tr>
                        <th :class="heading">Time</th>
                        <th :class="heading">Model</th>
                        <th :class="heading">Class</th>
                        <th :class="[heading, 'text-right']">HTTP</th>
                        <th :class="heading">Short message</th>
                        <th :class="heading">Generation</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in monitoring.errors" :key="row.id">
                        <td :class="[cell, 'whitespace-nowrap']">
                            {{ when(row.occurred_at) }}
                        </td>
                        <td :class="cell">{{ row.model_label }}</td>
                        <td :class="[cell, 'font-mono text-xs']">
                            {{ row.error_class }}
                        </td>
                        <td :class="[cell, 'text-right tabular-nums']">
                            {{ row.http_status ?? '—' }}
                        </td>
                        <td :class="cell">{{ row.message }}</td>
                        <td :class="[cell, 'font-mono text-xs']">
                            {{
                                row.generation_id
                                    ? shortId(row.generation_id)
                                    : '—'
                            }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
