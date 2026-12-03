<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeftRight, Search } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import DateFilter from '@/components/content/DateFilter.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    creditOutcome,
    ledgerActor,
    ledgerReference,
    signedCredits,
} from '@/lib/adminOps';
import { detailDate } from '@/lib/contentHistory';
import { formatUsd } from '@/lib/money';
import { useNavTarget } from '@/lib/navigation';
import { statusCatalog } from '@/lib/statuses';
import type { AdminTransactionsPageProps } from '@/types';

/** Read-only financial records (HLD A7 row 6); no refund controls (G-12). */
defineOptions({
    layout: { title: 'Transactions' },
});

const props = defineProps<AdminTransactionsPageProps>();

const navTarget = useNavTarget();
const now = ref<Date | null>(null);
const when = (iso: string) => detailDate(iso, now.value !== null);

function visit(change: Record<string, string | boolean | null>): void {
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries({
        ...props.filters,
        ...change,
    })) {
        if (value) {
            query[key] = value;
        }
    }

    router.get(window.location.pathname, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const pick = (key: string, value: string) =>
    visit({ [key]: value === 'all' ? null : value });

const showTab = (tab: string) =>
    visit({ tab, q: null, type: null, status: null, from: null, to: null });

const search = ref(props.filters.q ?? '');
let timer: ReturnType<typeof setTimeout> | null = null;

watch(search, (value) => {
    if (timer !== null) {
        clearTimeout(timer);
    }

    timer = setTimeout(() => {
        if ((props.filters.q ?? '') !== value.trim()) {
            visit({ q: value.trim() || null });
        }
    }, 300);
});
watch(
    () => props.filters.tab,
    () => (search.value = ''),
);

onMounted(() => (now.value = new Date()));
onBeforeUnmount(() => {
    if (timer !== null) {
        clearTimeout(timer);
    }
});

const types = Object.entries(statusCatalog.ledger).map(([value, item]) => ({
    value,
    label: item.label,
}));
const STATUSES = [
    { value: null, label: 'All' },
    { value: 'pending' as const, label: 'Pending' },
    { value: 'paid' as const, label: 'Paid' },
    { value: 'failed' as const, label: 'Failed' },
];

const userLink = (id: number) =>
    props.deletedUserIds.includes(id) ? null : navTarget(`/admin/users/${id}`);
const userName = (label: string) => label.replace(/ \(#\d+\)$/, '');
const shortStripe = (id: string | null) =>
    id === null ? '—' : `${id.slice(0, 12)}…${id.slice(-4)}`;

const toneClass = {
    success: 'font-semibold text-success',
    warning: 'text-warning',
    danger: 'text-danger',
    muted: 'text-muted-foreground',
};

const page = computed(() =>
    props.filters.tab === 'ledger' ? props.ledger : props.payments,
);

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
const cell = 'px-3 py-2.5 align-top';
</script>

<template>
    <Head title="Transactions" />

    <PageHeader
        title="Transactions"
        description="Read-only financial records. There are no refund controls in the MVP; refunds made by hand in Stripe are not synchronised."
    />

    <nav
        aria-label="Sections"
        class="flex shrink-0 gap-1 overflow-x-auto overflow-y-hidden border-b border-border"
    >
        <button
            v-for="item in [
                { value: 'ledger' as const, label: 'Credit Ledger' },
                { value: 'payments' as const, label: 'Payments' },
            ]"
            :key="item.value"
            type="button"
            class="-mb-px shrink-0 border-b-2 px-3 py-2 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
            :class="
                filters.tab === item.value
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="filters.tab === item.value ? 'page' : undefined"
            @click="showTab(item.value)"
        >
            {{ item.label }}
        </button>
    </nav>

    <section
        aria-label="Records"
        class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-col gap-3 border-b border-border p-3 sm:flex-row sm:flex-wrap sm:items-center sm:p-4"
        >
            <template v-if="filters.tab === 'ledger'">
                <div class="relative min-w-0 flex-1 sm:min-w-60">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        class="pl-9"
                        placeholder="Search by user name or email"
                        aria-label="Search by user name or email"
                    />
                </div>
                <Select
                    :model-value="filters.type ?? 'all'"
                    @update:model-value="
                        (value) => pick('type', value as string)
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
                            v-for="option in types"
                            :key="option.value"
                            :value="option.value"
                            >{{ option.label }}</SelectItem
                        >
                    </SelectContent>
                </Select>
            </template>
            <div
                v-else
                class="flex gap-1 rounded-lg bg-muted p-1"
                role="group"
                aria-label="Status"
            >
                <button
                    v-for="option in STATUSES"
                    :key="option.label"
                    type="button"
                    class="h-8 flex-1 rounded-md px-3 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        filters.status === option.value
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="filters.status === option.value"
                    @click="visit({ status: option.value })"
                >
                    {{ option.label }}
                </button>
            </div>
            <DateFilter
                :from="filters.from"
                :to="filters.to"
                :now="now"
                custom-description="Show records between these days (both included)."
                @change="visit"
            />
        </div>

        <EmptyState
            v-if="page.data.length === 0"
            :icon="ArrowLeftRight"
            title="No records"
            description="Nothing matches these filters."
        />
        <div v-else class="relative overflow-x-auto">
            <table
                v-if="filters.tab === 'ledger'"
                class="w-full min-w-4xl text-left text-[13px]"
            >
                <thead class="bg-muted/60">
                    <tr>
                        <th :class="heading">Time</th>
                        <th :class="heading">User</th>
                        <th :class="heading">Type</th>
                        <th :class="heading">Reference</th>
                        <th :class="[heading, 'text-right']">Credits</th>
                        <th :class="[heading, 'text-right']">Balance after</th>
                        <th :class="heading">By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in ledger.data" :key="row.id">
                        <td :class="[cell, 'whitespace-nowrap']">
                            {{ when(row.created_at) }}
                        </td>
                        <td :class="[cell, 'whitespace-nowrap']">
                            <Link
                                v-if="userLink(row.user_id)?.available"
                                :href="userLink(row.user_id)!.href"
                                class="rounded-sm text-accent-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >{{ userName(row.user_label) }}</Link
                            >
                            <span v-else class="text-muted-foreground">{{
                                row.user_label
                            }}</span>
                        </td>
                        <td :class="cell">
                            <StatusBadge domain="ledger" :status="row.type" />
                        </td>
                        <td :class="cell">{{ ledgerReference(row) }}</td>
                        <td
                            :class="[
                                cell,
                                'text-right font-semibold tabular-nums',
                            ]"
                        >
                            {{ signedCredits(row.amount) }}
                        </td>
                        <td :class="[cell, 'text-right tabular-nums']">
                            {{ row.balance_after }}
                        </td>
                        <td :class="[cell, 'whitespace-nowrap']">
                            {{ ledgerActor(row) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <table v-else class="w-full min-w-4xl text-left text-[13px]">
                <thead class="bg-muted/60">
                    <tr>
                        <th :class="heading">Created</th>
                        <th :class="heading">User</th>
                        <th :class="heading">Package (snapshot)</th>
                        <th :class="[heading, 'text-right']">Amount</th>
                        <th :class="heading">Status</th>
                        <th :class="heading">Credits</th>
                        <th :class="heading">Stripe session / payment</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="row in payments.data" :key="row.id">
                        <td :class="[cell, 'whitespace-nowrap']">
                            {{ when(row.created_at) }}
                        </td>
                        <td :class="[cell, 'whitespace-nowrap']">
                            <Link
                                v-if="userLink(row.user_id)?.available"
                                :href="userLink(row.user_id)!.href"
                                class="rounded-sm text-accent-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >{{ userName(row.user_label) }}</Link
                            >
                            <span v-else class="text-muted-foreground">{{
                                row.user_label
                            }}</span>
                        </td>
                        <td :class="[cell, 'whitespace-nowrap']">
                            {{ row.package_name }} · {{ row.credits }}
                        </td>
                        <td :class="[cell, 'text-right tabular-nums']">
                            {{ formatUsd(row.amount_cents) }}
                        </td>
                        <td :class="cell">
                            <StatusBadge
                                domain="payment"
                                :status="row.status"
                            />
                        </td>
                        <td :class="[cell, toneClass[creditOutcome(row).tone]]">
                            {{ creditOutcome(row).text }}
                        </td>
                        <td :class="[cell, 'font-mono text-xs']">
                            <span
                                class="block"
                                :title="row.stripe_session_id"
                                >{{ shortStripe(row.stripe_session_id) }}</span
                            >
                            <span
                                class="block text-muted-foreground"
                                :title="
                                    row.stripe_payment_intent_id ?? undefined
                                "
                                >{{
                                    shortStripe(row.stripe_payment_intent_id)
                                }}</span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="page.data.length > 0" class="border-t border-border">
            <ListPagination :page="page" />
        </div>
        <p
            v-if="filters.tab === 'payments'"
            class="border-t border-border px-4 py-2.5 text-xs text-muted-foreground"
        >
            A paid-but-pending row raises a Critical alert; resending the event
            from Stripe lets the verified webhook grant the credits once. Admins
            can't grant purchase credits here.
        </p>
    </section>
</template>
