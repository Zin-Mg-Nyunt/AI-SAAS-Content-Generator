<script setup lang="ts">
import { computed } from 'vue';
import { niceMax } from '@/lib/adminDashboard';
import type { ProviderMonitoring, RequestBucket } from '@/types';

/**
 * Requests per bucket, stacked (HLD A7 Monitoring). Hand-made SVG (D-032);
 * the same numbers are in a table for screen readers.
 */
const props = defineProps<{
    buckets: RequestBucket[];
    unit: ProviderMonitoring['unit'];
}>();

const SERIES = [
    { key: 'completed', label: 'Completed', fill: 'var(--primary)' },
    { key: 'incomplete', label: 'Incomplete', fill: 'var(--warning)' },
    { key: 'failed', label: 'Failed', fill: 'var(--danger)' },
    {
        key: 'rate_limited',
        label: 'Rate-limited',
        fill: 'var(--muted-foreground)',
    },
] as const;

const total = (bucket: RequestBucket) =>
    SERIES.reduce((sum, series) => sum + bucket[series.key], 0);
const max = computed(() => niceMax(Math.max(0, ...props.buckets.map(total))));
const empty = computed(() => props.buckets.every((b) => total(b) === 0));

function label(start: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        timeZone: 'UTC',
        ...(props.unit === 'minute' || props.unit === 'hour'
            ? { hour: '2-digit', minute: '2-digit', hour12: false }
            : { day: 'numeric', month: 'short' }),
    }).format(new Date(start));
}

function segments(bucket: RequestBucket) {
    let top = 100;

    return SERIES.map((series) => {
        const height = (bucket[series.key] / max.value) * 100;
        top -= height;

        return { ...series, y: top, height };
    });
}

const summary = (bucket: RequestBucket) =>
    `${label(bucket.start)}: ${SERIES.map((s) => `${bucket[s.key]} ${s.label.toLowerCase()}`).join(', ')}`;
</script>

<template>
    <div class="flex flex-col gap-3">
        <ul class="flex flex-wrap gap-3 text-xs text-muted-foreground">
            <li
                v-for="series in SERIES"
                :key="series.key"
                class="flex items-center gap-1.5"
            >
                <span
                    class="size-2.5 rounded-xs"
                    :style="{ background: series.fill }"
                    aria-hidden="true"
                />{{ series.label }}
            </li>
        </ul>
        <p
            v-if="empty"
            class="py-12 text-center text-[13px] text-muted-foreground"
        >
            No requests in this range.
        </p>
        <template v-else>
            <div class="flex gap-2">
                <div
                    class="flex h-48 flex-col justify-between text-[11px] text-muted-foreground tabular-nums"
                    aria-hidden="true"
                >
                    <span>{{ max }}</span
                    ><span>{{ max / 2 }}</span
                    ><span>0</span>
                </div>
                <svg
                    class="h-48 min-w-0 flex-1"
                    :viewBox="`0 0 ${buckets.length * 10} 100`"
                    preserveAspectRatio="none"
                    aria-hidden="true"
                >
                    <g v-for="(bucket, index) in buckets" :key="bucket.start">
                        <title>{{ summary(bucket) }}</title>
                        <rect
                            v-for="part in segments(bucket)"
                            :key="part.key"
                            :x="index * 10 + 1"
                            width="8"
                            :y="part.y"
                            :height="part.height"
                            :fill="part.fill"
                        />
                    </g>
                </svg>
            </div>
            <div
                class="flex justify-between pl-7 text-[11px] text-muted-foreground"
                aria-hidden="true"
            >
                <span>{{ label(buckets[0].start) }}</span>
                <span>{{
                    label(buckets[Math.floor(buckets.length / 2)].start)
                }}</span>
                <span>{{ label(buckets[buckets.length - 1].start) }}</span>
            </div>
        </template>
        <table class="sr-only">
            <caption>
                Requests per
                {{
                    unit
                }}
            </caption>
            <tbody>
                <tr v-for="bucket in buckets" :key="bucket.start">
                    <td>{{ summary(bucket) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
