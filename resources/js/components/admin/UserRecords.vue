<script setup lang="ts">
import { Lock } from '@lucide/vue';
import DateFilter from '@/components/content/DateFilter.vue';
import ListPagination from '@/components/ListPagination.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    changeReason,
    describeChange,
    generationNumber,
} from '@/lib/adminUsers';
import { detailDate } from '@/lib/contentHistory';
import { formatUsd } from '@/lib/money';
import { statusCatalog } from '@/lib/statuses';
import type { AdminUserDetailPageProps } from '@/types';

/**
 * User Detail record tabs (design p13–p16). Metadata only: never a prompt,
 * title or generated text (G-9).
 */
const props = defineProps<
    Pick<
        AdminUserDetailPageProps,
        'filters' | 'generations' | 'transactions' | 'activity' | 'actions'
    > & { now: Date | null }
>();

const emit = defineEmits<{
    filter: [change: Partial<AdminUserDetailPageProps['filters']>];
}>();

const when = (iso: string) => detailDate(iso, props.now !== null);

const generationStatuses = Object.entries(statusCatalog.generation).filter(
    ([key]) => !['queued', 'processing', 'streaming'].includes(key),
);
const ledgerTypes = Object.entries(statusCatalog.ledger);

const signed = (value: number) =>
    value > 0 ? `+${value}` : value < 0 ? `−${Math.abs(value)}` : '0';

const number = (value: number | null) =>
    value === null ? '—' : value.toLocaleString('en-US');

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
const cell = 'px-3 py-2.5 align-top';
const empty = 'p-6 text-center text-[13px] text-muted-foreground';
</script>

<template>
    <section
        class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <h2 class="flex items-center gap-2 text-[15px] font-semibold">
                {{
                    {
                        content: 'Content History',
                        credits: 'Credit Transactions',
                        activity: 'Account Activity',
                        actions: 'Admin Actions on this user',
                        overview: '',
                    }[filters.tab]
                }}
                <span
                    v-if="filters.tab === 'content'"
                    class="inline-flex items-center gap-1 rounded-full border border-border px-2 py-0.5 text-xs font-normal text-muted-foreground"
                >
                    <Lock class="size-3" aria-hidden="true" />Metadata only
                </span>
            </h2>

            <div
                v-if="filters.tab === 'content'"
                class="flex flex-col gap-2 sm:flex-row"
            >
                <Select
                    :model-value="filters.status ?? 'all'"
                    @update:model-value="
                        (value) =>
                            emit('filter', {
                                status:
                                    value === 'all'
                                        ? null
                                        : (value as typeof filters.status),
                            })
                    "
                >
                    <SelectTrigger
                        class="w-full sm:w-44"
                        aria-label="Filter by status"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All statuses</SelectItem>
                        <SelectItem
                            v-for="[value, status] in generationStatuses"
                            :key="value"
                            :value="value"
                            >{{ status.label }}</SelectItem
                        >
                    </SelectContent>
                </Select>
                <DateFilter
                    :from="filters.from"
                    :to="filters.to"
                    :now="now"
                    @change="(range) => emit('filter', range)"
                />
            </div>

            <Select
                v-else-if="filters.tab === 'credits'"
                :model-value="filters.type ?? 'all'"
                @update:model-value="
                    (value) =>
                        emit('filter', {
                            type:
                                value === 'all'
                                    ? null
                                    : (value as typeof filters.type),
                        })
                "
            >
                <SelectTrigger
                    class="w-full sm:w-52"
                    aria-label="Filter by type"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">All types</SelectItem>
                    <SelectItem
                        v-for="[value, type] in ledgerTypes"
                        :key="value"
                        :value="value"
                        >{{ type.label }}</SelectItem
                    >
                </SelectContent>
            </Select>
        </div>

        <template v-if="filters.tab === 'content'">
            <p v-if="generations.data.length === 0" :class="empty">
                No generations to show.
            </p>
            <template v-else>
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-4xl text-left text-[13px]">
                        <thead class="bg-muted/60">
                            <tr>
                                <th :class="heading">Generation</th>
                                <th :class="heading">Content</th>
                                <th :class="heading">Template</th>
                                <th :class="heading">Tone</th>
                                <th :class="heading">Lang</th>
                                <th :class="heading">Status</th>
                                <th :class="heading">Model</th>
                                <th :class="[heading, 'text-right']">
                                    Tokens in / out
                                </th>
                                <th :class="heading">Error class</th>
                                <th :class="heading">Created</th>
                                <th :class="heading">Updated</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="row in generations.data" :key="row.id">
                                <td
                                    :class="[cell, 'font-mono']"
                                    :title="row.id"
                                >
                                    {{ generationNumber(row.id) }}
                                </td>
                                <td
                                    :class="[cell, 'font-mono']"
                                    :title="row.content_id ?? undefined"
                                >
                                    {{
                                        row.content_id
                                            ? generationNumber(row.content_id)
                                            : '—'
                                    }}
                                </td>
                                <td :class="cell">
                                    {{ row.template_name }}
                                    <span
                                        v-if="row.template_deleted"
                                        class="block text-xs text-muted-foreground"
                                        >deleted template</span
                                    >
                                </td>
                                <td :class="cell">
                                    {{ row.tone_name }}
                                    <span
                                        v-if="row.custom_tone"
                                        class="block text-xs text-muted-foreground"
                                        >(custom)</span
                                    >
                                </td>
                                <td :class="cell">{{ row.language }}</td>
                                <td :class="cell">
                                    <StatusBadge
                                        domain="generation"
                                        :status="row.status"
                                    />
                                </td>
                                <td :class="[cell, 'font-mono text-xs']">
                                    {{ row.model_id ?? '—' }}
                                </td>
                                <td
                                    :class="[
                                        cell,
                                        'text-right whitespace-nowrap tabular-nums',
                                    ]"
                                >
                                    {{ number(row.input_tokens) }} /
                                    {{ number(row.output_tokens) }}
                                </td>
                                <td :class="[cell, 'font-mono text-xs']">
                                    {{ row.error_class ?? '—' }}
                                </td>
                                <td :class="[cell, 'whitespace-nowrap']">
                                    {{ when(row.created_at) }}
                                </td>
                                <td :class="[cell, 'whitespace-nowrap']">
                                    {{
                                        row.completed_at
                                            ? when(row.completed_at)
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-border">
                    <ListPagination :page="generations" />
                </div>
            </template>
        </template>

        <template v-else-if="filters.tab === 'credits'">
            <p v-if="transactions.data.length === 0" :class="empty">
                No transactions to show.
            </p>
            <template v-else>
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-2xl text-left text-[13px]">
                        <thead class="bg-muted/60">
                            <tr>
                                <th :class="heading">Date</th>
                                <th :class="heading">Type</th>
                                <th :class="heading">Reference</th>
                                <th :class="[heading, 'text-right']">
                                    Credits
                                </th>
                                <th :class="[heading, 'text-right']">
                                    Balance
                                </th>
                                <th :class="heading">Payment</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="row in transactions.data" :key="row.key">
                                <td :class="[cell, 'whitespace-nowrap']">
                                    {{ when(row.created_at) }}
                                </td>
                                <td :class="cell">
                                    <StatusBadge
                                        domain="ledger"
                                        :status="row.type"
                                    />
                                </td>
                                <td :class="cell">{{ row.reference }}</td>
                                <td
                                    :class="[
                                        cell,
                                        'text-right font-semibold tabular-nums',
                                    ]"
                                >
                                    {{ signed(row.credits) }}
                                </td>
                                <td :class="[cell, 'text-right tabular-nums']">
                                    {{ row.balance_after ?? '—' }}
                                </td>
                                <td :class="cell">
                                    <StatusBadge
                                        v-if="row.payment"
                                        domain="payment"
                                        :status="row.payment.status"
                                        :label="`${statusCatalog.payment[row.payment.status].label} · ${formatUsd(row.payment.amount_cents)}`"
                                    />
                                    <template v-else>—</template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-border">
                    <ListPagination :page="transactions" />
                </div>
            </template>
            <p
                class="border-t border-border px-4 py-2.5 text-xs text-muted-foreground"
            >
                Generation rows show "Generation #id", never the user's prompt.
            </p>
        </template>

        <template v-else-if="filters.tab === 'activity'">
            <p v-if="activity.length === 0" :class="empty">
                No account activity yet.
            </p>
            <div v-else class="relative overflow-x-auto">
                <table class="w-full min-w-2xl text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">Time</th>
                            <th :class="heading">Event</th>
                            <th :class="heading">Method</th>
                            <th :class="heading">IP</th>
                            <th :class="heading">Device</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in activity" :key="row.key">
                            <td :class="[cell, 'whitespace-nowrap']">
                                {{ when(row.created_at) }}
                            </td>
                            <td :class="cell">
                                <StatusBadge
                                    domain="accountEvent"
                                    :status="row.event"
                                />
                            </td>
                            <td :class="cell">
                                {{
                                    row.method === null
                                        ? '—'
                                        : row.method === 'google'
                                          ? 'Google'
                                          : 'Password'
                                }}
                            </td>
                            <td :class="[cell, 'font-mono text-xs']">
                                {{ row.ip ?? '—' }}
                            </td>
                            <td :class="cell">{{ row.detail }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <template v-else-if="filters.tab === 'actions'">
            <p v-if="actions.length === 0" :class="empty">
                No admin actions on this user.
            </p>
            <div v-else class="relative overflow-x-auto">
                <table class="w-full min-w-3xl text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">Time</th>
                            <th :class="heading">Admin</th>
                            <th :class="heading">Action</th>
                            <th :class="heading">Before → after</th>
                            <th :class="heading">Reason</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="log in actions" :key="log.id">
                            <td :class="[cell, 'whitespace-nowrap']">
                                {{ when(log.created_at) }}
                            </td>
                            <td :class="[cell, 'whitespace-nowrap']">
                                {{ log.admin_name }}
                            </td>
                            <td :class="[cell, 'font-mono text-xs']">
                                {{ log.action }}
                            </td>
                            <td :class="cell">
                                {{ describeChange(log, now !== null) }}
                            </td>
                            <td :class="cell">{{ changeReason(log) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p
                class="border-t border-border px-4 py-2.5 text-xs text-muted-foreground"
            >
                Immutable · from Admin Activity Logs.
            </p>
        </template>
    </section>
</template>
