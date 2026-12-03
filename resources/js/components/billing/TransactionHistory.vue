<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Check, Clock, ReceiptText, X } from '@lucide/vue';
import DateFilter from '@/components/content/DateFilter.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import { Button } from '@/components/ui/button';
import {
    LEDGER_TYPE_BADGES,
    PAYMENT_STATUS_LABELS,
    TRANSACTION_TYPE_FILTERS,
    signedCredits,
    transactionDate,
} from '@/lib/billing';
import { formatUsd } from '@/lib/money';
import { useNavTarget } from '@/lib/navigation';
import type {
    Paginated,
    PaymentStatus,
    TransactionFilters,
    UserTransactionRow,
} from '@/types';

/**
 * Unified transaction history (HLD U5, C3, design p1): ledger rows and
 * payments without a ledger row yet (Pending, Failed). Type chips and the
 * date filter (D-030) reload only this list. Generation rows link to their
 * content, or show "Content deleted". Phones get a stacked list.
 */
defineProps<{
    transactions: Paginated<UserTransactionRow>;
    filters: TransactionFilters;
    now: Date | null;
}>();

const emit = defineEmits<{
    change: [patch: Partial<TransactionFilters>];
}>();

const navTarget = useNavTarget();

const badgeTone = {
    primary: 'bg-accent text-accent-foreground',
    muted: 'bg-muted text-muted-foreground',
    success: 'bg-success-soft text-success',
    info: 'bg-info-soft text-info',
} as const;

const statusStyle: Record<
    PaymentStatus,
    { icon: typeof Check; class: string }
> = {
    pending: { icon: Clock, class: 'bg-warning-soft text-warning' },
    paid: { icon: Check, class: 'bg-success-soft text-success' },
    failed: { icon: X, class: 'bg-danger-soft text-danger' },
};

function contentLink(row: UserTransactionRow) {
    return row.content_id ? navTarget(`/content/${row.content_id}`) : null;
}
</script>

<template>
    <section
        aria-labelledby="transactions-title"
        class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-wrap items-baseline justify-between gap-2 border-b border-border px-4 py-3 sm:px-5"
        >
            <h2 id="transactions-title" class="text-[15px] font-semibold">
                Transaction history
            </h2>
            <p class="text-xs text-muted-foreground">
                Every credit movement and payment
            </p>
        </div>

        <div
            class="flex flex-col gap-2 border-b border-border px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5"
        >
            <div
                class="flex flex-wrap gap-1.5"
                role="group"
                aria-label="Transaction type"
            >
                <Button
                    v-for="option in TRANSACTION_TYPE_FILTERS"
                    :key="option.label"
                    size="sm"
                    :variant="
                        filters.type === option.value ? 'secondary' : 'ghost'
                    "
                    class="h-7 rounded-full px-3 text-xs"
                    :class="
                        filters.type === option.value &&
                        'bg-accent text-accent-foreground hover:bg-accent'
                    "
                    :aria-pressed="filters.type === option.value"
                    @click="emit('change', { type: option.value })"
                >
                    {{ option.label }}
                </Button>
            </div>
            <DateFilter
                :from="filters.from"
                :to="filters.to"
                :now="now"
                any-label="All time"
                @change="(range) => emit('change', range)"
            />
        </div>

        <EmptyState
            v-if="transactions.data.length === 0"
            :icon="ReceiptText"
            title="No transactions"
            description="Nothing matches these filters."
        />

        <template v-else>
            <!-- Tablet and desktop: the table of design p1. -->
            <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-[13px]">
                    <thead
                        class="bg-muted/60 text-left text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        <tr>
                            <th scope="col" class="px-5 py-2.5 font-medium">
                                Date
                            </th>
                            <th scope="col" class="px-3 py-2.5 font-medium">
                                Type
                            </th>
                            <th scope="col" class="px-3 py-2.5 font-medium">
                                Description
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2.5 text-right font-medium"
                            >
                                Credits
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2.5 text-right font-medium"
                            >
                                Balance after
                            </th>
                            <th scope="col" class="px-5 py-2.5 font-medium">
                                Payment
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="row in transactions.data" :key="row.key">
                            <td
                                class="px-5 py-3 whitespace-nowrap text-muted-foreground tabular-nums"
                            >
                                <time :datetime="row.created_at">{{
                                    transactionDate(row.created_at, now)
                                }}</time>
                            </td>
                            <td class="px-3 py-3">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                                    :class="
                                        badgeTone[
                                            LEDGER_TYPE_BADGES[row.type].tone
                                        ]
                                    "
                                >
                                    {{ LEDGER_TYPE_BADGES[row.type].label }}
                                </span>
                            </td>
                            <td class="max-w-80 px-3 py-3">
                                <span
                                    v-if="row.content_deleted"
                                    class="text-muted-foreground"
                                    >Content deleted</span
                                >
                                <Link
                                    v-else-if="contentLink(row)?.available"
                                    :href="contentLink(row)!.href"
                                    class="line-clamp-1 text-link hover:underline"
                                >
                                    {{ row.description }}
                                </Link>
                                <span v-else class="line-clamp-1">{{
                                    row.description
                                }}</span>
                            </td>
                            <td
                                class="px-3 py-3 text-right font-semibold tabular-nums"
                                :class="row.credits === 0 && 'font-normal'"
                            >
                                {{ signedCredits(row.credits) }}
                            </td>
                            <td
                                class="px-3 py-3 text-right text-muted-foreground tabular-nums"
                            >
                                {{ row.balance_after ?? '—' }}
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span
                                    v-if="row.amount_cents !== null"
                                    class="inline-flex items-center gap-2"
                                >
                                    <span class="tabular-nums">{{
                                        formatUsd(row.amount_cents)
                                    }}</span>
                                    <span
                                        v-if="row.payment_status"
                                        class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            statusStyle[row.payment_status]
                                                .class
                                        "
                                    >
                                        <component
                                            :is="
                                                statusStyle[row.payment_status]
                                                    .icon
                                            "
                                            class="size-3"
                                            aria-hidden="true"
                                        />
                                        {{
                                            PAYMENT_STATUS_LABELS[
                                                row.payment_status
                                            ]
                                        }}
                                    </span>
                                </span>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Phones: one stacked item per row. -->
            <ul
                class="divide-y divide-border md:hidden"
                aria-label="Transactions"
            >
                <li
                    v-for="row in transactions.data"
                    :key="row.key"
                    class="flex flex-col gap-1.5 px-4 py-3 text-[13px]"
                >
                    <div class="flex items-center justify-between gap-3">
                        <span
                            class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="
                                badgeTone[LEDGER_TYPE_BADGES[row.type].tone]
                            "
                        >
                            {{ LEDGER_TYPE_BADGES[row.type].label }}
                        </span>
                        <span class="font-semibold tabular-nums">{{
                            signedCredits(row.credits)
                        }}</span>
                    </div>
                    <p class="min-w-0 break-words">
                        <span
                            v-if="row.content_deleted"
                            class="text-muted-foreground"
                            >Content deleted</span
                        >
                        <Link
                            v-else-if="contentLink(row)?.available"
                            :href="contentLink(row)!.href"
                            class="text-link hover:underline"
                        >
                            {{ row.description }}
                        </Link>
                        <span v-else>{{ row.description }}</span>
                    </p>
                    <div
                        class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-muted-foreground"
                    >
                        <time :datetime="row.created_at" class="tabular-nums">{{
                            transactionDate(row.created_at, now)
                        }}</time>
                        <span class="tabular-nums">
                            Balance {{ row.balance_after ?? '—' }}
                        </span>
                        <span
                            v-if="row.amount_cents !== null"
                            class="inline-flex items-center gap-1.5"
                        >
                            <span class="tabular-nums">{{
                                formatUsd(row.amount_cents)
                            }}</span>
                            <span
                                v-if="row.payment_status"
                                class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-medium"
                                :class="statusStyle[row.payment_status].class"
                            >
                                {{ PAYMENT_STATUS_LABELS[row.payment_status] }}
                            </span>
                        </span>
                    </div>
                </li>
            </ul>
        </template>

        <div class="border-t border-border">
            <ListPagination :page="transactions" />
        </div>
    </section>
</template>
