<script setup lang="ts">
import { CalendarDays, RefreshCw } from '@lucide/vue';
import { ref } from 'vue';
import FieldError from '@/components/FieldError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { DASHBOARD_RANGES } from '@/lib/adminDashboard';
import type { AdminDashboardPageProps, DashboardRange } from '@/types';

/** Header of the Admin Dashboard (HLD A7): date filter, Updated, Refresh. */
const props = defineProps<{
    filters: AdminDashboardPageProps['filters'];
    updatedAt: string | null;
    refreshing: boolean;
}>();

const emit = defineEmits<{
    change: [query: { range: DashboardRange; from?: string; to?: string }];
    refresh: [];
}>();

const customOpen = ref(false);
const from = ref('');
const to = ref('');
const error = ref<string | null>(null);

function choose(range: DashboardRange): void {
    if (range === 'custom') {
        from.value = props.filters.from;
        to.value = props.filters.to;
        error.value = null;
        customOpen.value = true;

        return;
    }

    emit('change', { range });
}

function applyCustom(): void {
    if (!from.value || !to.value || from.value > to.value) {
        error.value = 'Choose a start date on or before the end date.';

        return;
    }

    customOpen.value = false;
    emit('change', { range: 'custom', from: from.value, to: to.value });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-3">
        <div
            class="flex max-w-full flex-wrap gap-1 rounded-lg bg-muted p-1"
            role="group"
            aria-label="Date range"
        >
            <button
                v-for="option in DASHBOARD_RANGES"
                :key="option.value"
                type="button"
                class="inline-flex h-8 items-center gap-1.5 rounded-md px-3 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="
                    filters.range === option.value
                        ? 'bg-card text-foreground shadow-xs'
                        : 'text-muted-foreground hover:text-foreground'
                "
                :aria-pressed="filters.range === option.value"
                @click="choose(option.value)"
            >
                <CalendarDays
                    v-if="option.value === 'custom'"
                    class="size-3.5"
                    aria-hidden="true"
                />
                {{ option.label }}
            </button>
        </div>
        <span
            v-if="updatedAt"
            class="text-[13px] text-muted-foreground tabular-nums"
        >
            Updated {{ updatedAt }}
        </span>
        <Button
            variant="outline"
            size="sm"
            :disabled="refreshing"
            @click="emit('refresh')"
        >
            <RefreshCw
                class="size-4"
                :class="refreshing && 'motion-safe:animate-spin'"
            />
            Refresh
        </Button>
    </div>

    <Dialog v-model:open="customOpen">
        <DialogContent class="sm:max-w-sm">
            <form class="flex flex-col gap-4" @submit.prevent="applyCustom">
                <DialogHeader class="text-left">
                    <DialogTitle>Custom date range</DialogTitle>
                    <DialogDescription>
                        Both days are included.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <Label for="dashboard-from">From</Label>
                        <Input id="dashboard-from" v-model="from" type="date" />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <Label for="dashboard-to">To</Label>
                        <Input id="dashboard-to" v-model="to" type="date" />
                    </div>
                </div>
                <FieldError
                    id="dashboard-range-error"
                    :message="error ?? undefined"
                />
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="customOpen = false"
                    >
                        Cancel
                    </Button>
                    <Button type="submit">Apply</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
