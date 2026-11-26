<script setup lang="ts">
import { CalendarDays, CircleCheck, Coins } from '@lucide/vue';
import { computed } from 'vue';
import StatCard from '@/components/StatCard.vue';
import { useNavTarget } from '@/lib/navigation';
import type { DashboardStats } from '@/types';

/** Row 1 of the dashboard (HLD U1): numbers come from the server, never computed here. */
const props = defineProps<{
    stats: DashboardStats;
}>();

const navTarget = useNavTarget();
const billing = computed(() => navTarget('/billing'));

const creditsHelper = computed(() => {
    const reserved = props.stats.reserved_credits;

    if (reserved === 0) {
        return 'Balance minus reserved';
    }

    return `${reserved} ${reserved === 1 ? 'credit' : 'credits'} reserved for the running generation`;
});
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-3">
        <StatCard
            label="Available Credits"
            :icon="Coins"
            :value="stats.available_credits"
            :helper="creditsHelper"
            :href="billing.available ? billing.href : undefined"
        />
        <StatCard
            label="Total Generations"
            :icon="CircleCheck"
            :value="stats.total_generations"
            helper="Completed, all time"
        />
        <StatCard
            label="Credits used this month"
            :icon="CalendarDays"
            :value="stats.credits_used_this_month"
            :helper="stats.month_label"
        />
    </div>
</template>
