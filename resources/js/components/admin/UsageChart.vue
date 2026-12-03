<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { bucketLabel, niceMax, usageBars } from '@/lib/adminDashboard';
import type { UsageSeries } from '@/types';

/**
 * Generation usage (HLD A7 row 3): stacked bars of completed, incomplete and
 * failed generations per bucket, for all models or one. Hand-made SVG (user
 * decision, D-032); a table of the same numbers is given to screen readers.
 */
const props = defineProps<{
    series: UsageSeries;
    rangeLabel: string;
}>();

const ALL = 'all';
const model = ref(ALL);

const bars = computed(() =>
    usageBars(props.series, model.value === ALL ? null : model.value),
);
const max = computed(() =>
    niceMax(Math.max(0, ...bars.value.map((bar) => bar.total))),
);
const ticks = computed(() => [4, 3, 2, 1, 0].map((i) => (max.value / 4) * i));
const hasData = computed(() => bars.value.some((bar) => bar.total > 0));

/** Up to five evenly spaced axis labels. */
const axis = computed(() => {
    const count = bars.value.length;
    const wanted = Math.min(5, count);

    return Array.from({ length: wanted }, (_, i) =>
        wanted === 1 ? 0 : Math.round((i * (count - 1)) / (wanted - 1)),
    ).map((index) => bucketLabel(bars.value[index].start, props.series.unit));
});

const SERIES = [
    { key: 'completed', label: 'Completed', fill: 'var(--primary)' },
    { key: 'incomplete', label: 'Incomplete', fill: 'var(--warning)' },
    { key: 'failed', label: 'Failed', fill: 'var(--danger)' },
] as const;

/** Rects of one bar, bottom up, in a 100-high drawing. */
function segments(index: number) {
    const bar = bars.value[index];
    let top = 100;

    return SERIES.map((series) => {
        const height = (bar[series.key] / max.value) * 100;

        top -= height;

        return { ...series, y: top, height };
    });
}

const active = ref<number | null>(null);

function onPointer(event: PointerEvent): void {
    const box = (event.currentTarget as Element).getBoundingClientRect();
    const index = Math.floor(
        ((event.clientX - box.left) / box.width) * bars.value.length,
    );

    active.value = Math.min(bars.value.length - 1, Math.max(0, index));
}

function step(delta: number): void {
    const start = active.value ?? (delta > 0 ? -1 : bars.value.length);

    active.value = Math.min(bars.value.length - 1, Math.max(0, start + delta));
}

const tooltip = computed(() => {
    const bar = active.value === null ? null : bars.value[active.value];

    return bar
        ? {
              ...bar,
              label: bucketLabel(bar.start, props.series.unit),
              left: ((active.value! + 0.5) / bars.value.length) * 100,
          }
        : null;
});
</script>

<template>
    <section
        aria-labelledby="usage-title"
        class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-3"
        >
            <div>
                <h2 id="usage-title" class="text-[15px] font-semibold">
                    Generation usage
                </h2>
                <p class="text-xs text-muted-foreground">
                    Per {{ series.unit }} · {{ rangeLabel }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <ul class="flex gap-3 text-xs text-muted-foreground">
                    <li
                        v-for="item in SERIES"
                        :key="item.key"
                        class="flex items-center gap-1.5"
                    >
                        <span
                            class="size-2.5 rounded-sm"
                            :style="{ background: item.fill }"
                            aria-hidden="true"
                        />
                        {{ item.label }}
                    </li>
                </ul>
                <Select v-model="model">
                    <SelectTrigger class="w-52" aria-label="Model">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">All models</SelectItem>
                        <SelectItem
                            v-for="option in series.models"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </div>

        <p
            v-if="!hasData"
            class="px-5 py-12 text-center text-sm text-muted-foreground"
        >
            No generations in this range.
        </p>

        <div v-else class="flex gap-3 px-5 pt-4 pb-3">
            <div
                class="flex h-48 flex-col justify-between text-right text-xs text-muted-foreground tabular-nums"
                aria-hidden="true"
            >
                <span v-for="tick in ticks" :key="tick" class="leading-none">
                    {{ tick.toLocaleString() }}
                </span>
            </div>
            <div class="min-w-0 flex-1">
                <div
                    class="relative h-48 rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    tabindex="0"
                    role="group"
                    aria-label="Usage chart. Use the left and right arrow keys to read each bar."
                    @keydown.left.prevent="step(-1)"
                    @keydown.right.prevent="step(1)"
                    @blur="active = null"
                >
                    <div
                        class="pointer-events-none absolute inset-0 flex flex-col justify-between"
                        aria-hidden="true"
                    >
                        <span
                            v-for="tick in ticks"
                            :key="tick"
                            class="border-t border-border/70"
                        />
                    </div>
                    <svg
                        class="relative size-full"
                        :viewBox="`0 0 ${bars.length * 10} 100`"
                        preserveAspectRatio="none"
                        aria-hidden="true"
                        @pointermove="onPointer"
                        @pointerdown="onPointer"
                        @pointerleave="active = null"
                    >
                        <g v-for="(bar, index) in bars" :key="bar.start">
                            <rect
                                v-for="part in segments(index)"
                                :key="part.key"
                                :x="index * 10 + 0.8"
                                :y="part.y"
                                width="8.4"
                                :height="part.height"
                                :fill="part.fill"
                                :opacity="
                                    active === null || active === index
                                        ? 1
                                        : 0.45
                                "
                            />
                        </g>
                    </svg>
                    <div
                        v-if="tooltip"
                        class="pointer-events-none absolute top-0 z-10 rounded-md border border-border bg-popover px-3 py-2 text-xs whitespace-nowrap text-popover-foreground shadow-md"
                        :style="{
                            left: `${tooltip.left}%`,
                            transform: `translateX(-${tooltip.left}%)`,
                        }"
                        role="status"
                    >
                        <p class="font-semibold">{{ tooltip.label }}</p>
                        <p v-for="item in SERIES" :key="item.key">
                            {{ item.label }}:
                            {{ tooltip[item.key].toLocaleString() }}
                        </p>
                    </div>
                </div>
                <div
                    class="mt-2 flex justify-between text-xs text-muted-foreground"
                    aria-hidden="true"
                >
                    <span v-for="label in axis" :key="label">{{ label }}</span>
                </div>
            </div>
        </div>

        <table class="sr-only">
            <caption>
                Generations per
                {{
                    series.unit
                }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">Time</th>
                    <th v-for="item in SERIES" :key="item.key" scope="col">
                        {{ item.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="bar in bars" :key="bar.start">
                    <th scope="row">
                        {{ bucketLabel(bar.start, series.unit) }}
                    </th>
                    <td v-for="item in SERIES" :key="item.key">
                        {{ bar[item.key] }}
                    </td>
                </tr>
            </tbody>
        </table>
    </section>
</template>
