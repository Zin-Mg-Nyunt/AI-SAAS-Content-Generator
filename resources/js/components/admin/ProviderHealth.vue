<script setup lang="ts">
import { Cpu } from '@lucide/vue';
import NavButton from '@/components/NavButton.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import {
    formatLatency,
    formatRate,
    noTrafficNote,
    observedAgo,
} from '@/lib/adminDashboard';
import type { ModelHealthTile } from '@/types';

/** AI provider health (HLD A7 row 2): one tile per configured model, live. */
defineProps<{
    tiles: ModelHealthTile[];
    now: Date | null;
}>();
</script>

<template>
    <section
        aria-labelledby="health-title"
        class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-3"
        >
            <h2
                id="health-title"
                class="flex items-center gap-2 text-[15px] font-semibold"
            >
                <Cpu class="size-4" aria-hidden="true" />
                AI provider health
                <Badge variant="secondary" class="text-[11px]">live</Badge>
            </h2>
            <NavButton
                href="/admin/providers?tab=monitoring"
                variant="link"
                size="sm"
                class="px-0 text-[13px]"
            >
                Open monitoring
            </NavButton>
        </div>
        <ul class="divide-y divide-border">
            <li
                v-for="tile in tiles"
                :key="tile.model_id"
                class="flex flex-col gap-2 px-5 py-3"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-mono text-[13px] font-semibold">
                        {{ tile.model_id }}
                    </h3>
                    <Badge v-if="tile.is_active_model" variant="outline">
                        Active model
                    </Badge>
                </div>
                <p
                    v-if="noTrafficNote(tile, now)"
                    class="text-[13px] text-muted-foreground"
                >
                    {{ noTrafficNote(tile, now) }}
                </p>
                <div v-else class="flex flex-wrap items-center gap-2">
                    <StatusBadge domain="health" :status="tile.status" />
                    <span
                        v-if="tile.last_observed_at && now"
                        class="text-xs text-muted-foreground"
                    >
                        last observed
                        {{ observedAgo(tile.last_observed_at, now) }}
                    </span>
                </div>
                <dl class="grid grid-cols-3 gap-2 text-xs">
                    <div>
                        <dt class="text-muted-foreground">
                            Success rate (1 h)
                        </dt>
                        <dd class="text-sm font-semibold tabular-nums">
                            {{ formatRate(tile.success_rate_last_hour) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            Median first token
                        </dt>
                        <dd class="text-sm font-semibold tabular-nums">
                            {{ formatLatency(tile.median_first_token_ms) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Concurrency</dt>
                        <dd class="text-sm font-semibold tabular-nums">
                            {{ tile.active_requests }} /
                            {{ tile.max_concurrency }}
                        </dd>
                    </div>
                </dl>
            </li>
        </ul>
    </section>
</template>
