<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import NavButton from '@/components/NavButton.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { activityVerb } from '@/lib/adminDashboard';
import { relativeTime, shortDate } from '@/lib/dashboard';
import { formatUsd } from '@/lib/money';
import { useNavTarget } from '@/lib/navigation';
import type { AdminOps, RecentPayment } from '@/types';

/** Rows 4 and 5 (HLD A7): recent payments, admin activity, contact messages. */
const props = defineProps<{
    payments: RecentPayment[];
    ops: AdminOps;
    now: Date | null;
}>();

const navTarget = useNavTarget();
const messageRows = computed(() =>
    props.ops.messages.map((message) => ({
        message,
        target: navTarget(`/admin/messages?message=${message.id}`),
    })),
);

function when(iso: string): string {
    return props.now
        ? relativeTime(iso, props.now)
        : shortDate(iso, false, 'UTC');
}
</script>

<template>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <section
            aria-labelledby="payments-title"
            class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
        >
            <div
                class="flex items-center justify-between border-b border-border px-5 py-3"
            >
                <h2 id="payments-title" class="text-[15px] font-semibold">
                    Recent payments
                </h2>
                <NavButton
                    href="/admin/transactions?tab=payments"
                    variant="link"
                    size="sm"
                    class="px-0 text-[13px]"
                >
                    View all
                </NavButton>
            </div>
            <p
                v-if="payments.length === 0"
                class="px-5 py-8 text-center text-sm text-muted-foreground"
            >
                No payments in this range.
            </p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-[13px]">
                    <thead
                        class="bg-muted/60 text-left text-xs text-muted-foreground uppercase"
                    >
                        <tr>
                            <th scope="col" class="px-5 py-2 font-medium">
                                User
                            </th>
                            <th scope="col" class="px-3 py-2 font-medium">
                                Package
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-medium"
                            >
                                Amount
                            </th>
                            <th scope="col" class="px-3 py-2 font-medium">
                                Status
                            </th>
                            <th scope="col" class="px-5 py-2 font-medium">
                                Time
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="payment in payments" :key="payment.id">
                            <td class="px-5 py-2.5 whitespace-nowrap">
                                {{ payment.user_label }}
                            </td>
                            <td class="px-3 py-2.5">
                                {{ payment.package_name }}
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ formatUsd(payment.amount_cents) }}
                            </td>
                            <td class="px-3 py-2.5">
                                <StatusBadge
                                    domain="payment"
                                    :status="payment.status"
                                />
                            </td>
                            <td
                                class="px-5 py-2.5 whitespace-nowrap text-muted-foreground"
                            >
                                {{ when(payment.created_at) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            aria-labelledby="activity-title"
            class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
        >
            <div
                class="flex items-center justify-between border-b border-border px-5 py-3"
            >
                <h2
                    id="activity-title"
                    class="flex items-center gap-2 text-[15px] font-semibold"
                >
                    Recent admin activity
                    <Badge variant="secondary" class="text-[11px]">live</Badge>
                </h2>
                <NavButton
                    href="/admin/activity-logs"
                    variant="link"
                    size="sm"
                    class="px-0 text-[13px]"
                >
                    View all
                </NavButton>
            </div>
            <p
                v-if="ops.activities.length === 0"
                class="px-5 py-8 text-center text-sm text-muted-foreground"
            >
                No admin activity yet.
            </p>
            <ul v-else class="divide-y divide-border">
                <li
                    v-for="activity in ops.activities"
                    :key="activity.id"
                    class="flex items-start justify-between gap-3 px-5 py-2.5 text-[13px]"
                >
                    <p class="min-w-0 break-words">
                        <span class="font-semibold">{{
                            activity.admin_name
                        }}</span>
                        {{ activityVerb(activity.action) }}
                        <span class="font-semibold">{{
                            activity.target_label
                        }}</span>
                    </p>
                    <span class="shrink-0 text-xs text-muted-foreground">
                        {{ when(activity.created_at) }}
                    </span>
                </li>
            </ul>
        </section>
    </div>

    <section
        aria-labelledby="messages-title"
        class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-3"
        >
            <h2
                id="messages-title"
                class="flex items-center gap-2 text-[15px] font-semibold"
            >
                Recent contact messages
                <Badge v-if="ops.new_messages > 0" variant="secondary">
                    {{ ops.new_messages }} new
                </Badge>
            </h2>
            <NavButton href="/admin/messages" variant="outline" size="sm">
                View All Messages
            </NavButton>
        </div>
        <p
            v-if="messageRows.length === 0"
            class="px-5 py-8 text-center text-sm text-muted-foreground"
        >
            No contact messages yet.
        </p>
        <ul v-else class="divide-y divide-border">
            <li v-for="row in messageRows" :key="row.message.id">
                <component
                    :is="row.target.available ? Link : 'div'"
                    v-bind="
                        row.target.available ? { href: row.target.href } : {}
                    "
                    class="grid grid-cols-[4rem_minmax(0,1fr)_auto] items-center gap-x-3 px-5 py-2.5 text-[13px] sm:grid-cols-[4rem_10rem_minmax(0,1fr)_auto]"
                    :class="
                        row.target.available &&
                        'hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset'
                    "
                >
                    <StatusBadge
                        domain="message"
                        :status="row.message.status"
                    />
                    <span class="truncate font-semibold">{{
                        row.message.name
                    }}</span>
                    <span
                        class="order-last col-span-2 col-start-2 truncate sm:order-none sm:col-span-1 sm:col-start-auto"
                        >{{ row.message.subject }}</span
                    >
                    <span
                        class="text-right text-xs whitespace-nowrap text-muted-foreground"
                    >
                        {{ when(row.message.created_at) }}
                    </span>
                </component>
            </li>
        </ul>
    </section>
</template>
