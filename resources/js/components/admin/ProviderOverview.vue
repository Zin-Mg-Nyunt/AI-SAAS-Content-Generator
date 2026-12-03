<script setup lang="ts">
import { Activity, Bot, Hourglass } from '@lucide/vue';
import { computed } from 'vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { noTrafficNote, observedAgo } from '@/lib/adminDashboard';
import type { AdminProvidersPageProps } from '@/types';

/** AI Providers → Overview: live status per model, active and queued. */
const props = defineProps<
    Pick<AdminProvidersPageProps, 'models' | 'health' | 'queue'> & {
        now: Date | null;
    }
>();

const rows = computed(() =>
    [...props.models]
        .sort(
            (a, b) =>
                Number(b.is_active_for_generation) -
                Number(a.is_active_for_generation),
        )
        .map((model) => {
            const health = props.health.find((h) => h.model_id === model.id);
            const quota =
                health && model.rpd_limit
                    ? Math.min(
                          100,
                          Math.round(
                              (health.requests_today / model.rpd_limit) * 100,
                          ),
                      )
                    : null;

            return { model, health, quota };
        }),
);

const of = (value: number, limit: number | null) =>
    `${value.toLocaleString('en-US')} / ${limit?.toLocaleString('en-US') ?? 'no limit'}`;
</script>

<template>
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,2fr)_1fr]">
        <ul class="flex min-w-0 flex-col gap-3">
            <li
                v-for="{ model, health, quota } in rows"
                :key="model.id"
                class="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 shadow-xs"
            >
                <div class="flex flex-wrap items-center gap-2.5">
                    <Bot
                        class="size-5 shrink-0 text-accent-foreground"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <h2 class="font-mono text-sm font-semibold break-all">
                            {{ model.model_id }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{
                                model.is_active_for_generation
                                    ? 'Active generation model'
                                    : 'Not used for generation'
                            }}
                        </p>
                    </div>
                    <StatusBadge
                        v-if="health"
                        domain="health"
                        :status="health.status"
                    />
                </div>
                <template v-if="health">
                    <p
                        v-if="now && noTrafficNote(health, now)"
                        class="text-xs text-muted-foreground"
                    >
                        {{ noTrafficNote(health, now) }}
                    </p>
                    <dl
                        class="grid grid-cols-2 gap-2 text-[13px] sm:grid-cols-4"
                    >
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Active / max
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ health.active_requests }} /
                                {{ model.max_concurrency }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                This minute vs RPM
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{
                                    of(
                                        health.requests_this_minute,
                                        model.rpm_limit,
                                    )
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Today vs RPD
                            </dt>
                            <dd class="font-semibold tabular-nums">
                                {{ of(health.requests_today, model.rpd_limit) }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Last success
                            </dt>
                            <dd class="font-semibold">
                                {{
                                    now && health.last_success_at
                                        ? observedAgo(
                                              health.last_success_at,
                                              now,
                                          )
                                        : '—'
                                }}
                            </dd>
                        </div>
                    </dl>
                    <div v-if="quota !== null" class="flex flex-col gap-1">
                        <p
                            class="flex justify-between text-xs text-muted-foreground"
                        >
                            <span>Daily quota used</span
                            ><span>{{ quota }}%</span>
                        </p>
                        <div class="h-1.5 rounded-full bg-muted">
                            <div
                                class="h-full rounded-full bg-primary"
                                :style="{ width: `${quota}%` }"
                            />
                        </div>
                    </div>
                </template>
            </li>
        </ul>
        <div class="grid grid-cols-1 content-start gap-3 sm:grid-cols-2">
            <div class="rounded-lg border border-border bg-card p-4 shadow-xs">
                <p
                    class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
                >
                    <Activity class="size-3.5" aria-hidden="true" />Active
                    requests
                </p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ queue.active }}
                </p>
                <p class="text-xs text-muted-foreground">live · 15 s</p>
            </div>
            <div class="rounded-lg border border-border bg-card p-4 shadow-xs">
                <p
                    class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
                >
                    <Hourglass class="size-3.5" aria-hidden="true" />Queue
                    length
                </p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ queue.length }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{
                        queue.oldest_wait_s === null
                            ? 'Nothing waiting'
                            : `Oldest waiting ${queue.oldest_wait_s} s`
                    }}
                </p>
            </div>
        </div>
    </div>
</template>
