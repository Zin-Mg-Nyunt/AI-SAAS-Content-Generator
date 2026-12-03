<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ScrollText, X } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import ActiveSwitch from '@/components/admin/ActiveSwitch.vue';
import DateFilter from '@/components/content/DateFilter.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { changedFields } from '@/lib/adminOps';
import { detailDate } from '@/lib/contentHistory';
import { statusCatalog } from '@/lib/statuses';
import type {
    ActivityLog,
    ActivityLogsPageProps,
    ErrorLogGroup,
} from '@/types';

/**
 * Activity Logs (HLD A7 row 8, G-2): Admin Activity and System Errors, both
 * read-only. Secrets arrive redacted; user content can't appear (G-9, C7.5).
 */
defineOptions({
    layout: { title: 'Activity Logs' },
});

const props = defineProps<ActivityLogsPageProps>();

const now = ref<Date | null>(null);
const when = (iso: string) => detailDate(iso, now.value !== null);
onMounted(() => (now.value = new Date()));

function visit(change: Record<string, string | boolean | null>): void {
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries({
        ...props.filters,
        ...change,
    })) {
        if (value) {
            query[key] = value === true ? '1' : value;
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
    visit({
        tab,
        admin: null,
        action: null,
        target: null,
        level: null,
        category: null,
        critical: false,
        from: null,
        to: null,
    });

const options = (values: string[]) =>
    values.map((value) => ({ value, label: value.replace(/_/g, ' ') }));
const admins = computed(() =>
    props.options.admins.map((value) => ({ value, label: value })),
);
const actions = computed(() =>
    props.options.actions.map((value) => ({ value, label: value })),
);
const targets = computed(() => options(props.options.targets));
const levels = Object.entries(statusCatalog.errorLevel).map(
    ([value, item]) => ({ value, label: item.label }),
);
const categories = options([
    'app',
    'auth',
    'payment',
    'provider',
    'generation',
]);

const log = ref<ActivityLog | null>(null);
const error = ref<ErrorLogGroup | null>(null);
// A new page or filter closes the details.
watch(
    () => [props.logs, props.errors],
    () => {
        log.value = null;
        error.value = null;
    },
);

const open = computed(() =>
    props.filters.tab === 'activity' ? log.value : error.value,
);
const page = computed(() =>
    props.filters.tab === 'activity' ? props.logs : props.errors,
);

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide whitespace-nowrap text-muted-foreground uppercase';
const cell = 'px-3 py-2.5 align-top';
</script>

<template>
    <Head title="Activity Logs" />

    <PageHeader
        title="Activity Logs"
        description="Immutable records. Secrets are redacted; user content can't appear because admins can't act on it."
    />

    <nav
        aria-label="Sections"
        class="flex shrink-0 gap-1 overflow-x-auto overflow-y-hidden border-b border-border"
    >
        <button
            v-for="item in [
                { value: 'activity' as const, label: 'Admin Activity' },
                { value: 'errors' as const, label: 'System Errors' },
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

    <div
        class="grid grid-cols-1 items-start gap-4"
        :class="open && 'xl:grid-cols-[minmax(0,1fr)_22rem]'"
    >
        <section
            aria-label="Records"
            class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
        >
            <div
                class="flex flex-col gap-3 border-b border-border p-3 sm:flex-row sm:flex-wrap sm:items-center sm:p-4"
            >
                <template v-if="filters.tab === 'activity'">
                    <Select
                        :model-value="filters.admin ?? 'all'"
                        @update:model-value="
                            (value) => pick('admin', value as string)
                        "
                    >
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filter by admin"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All admins</SelectItem>
                            <SelectItem
                                v-for="option in admins"
                                :key="option.value"
                                :value="option.value"
                                >{{ option.label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                    <Select
                        :model-value="filters.action ?? 'all'"
                        @update:model-value="
                            (value) => pick('action', value as string)
                        "
                    >
                        <SelectTrigger
                            class="w-full sm:w-52"
                            aria-label="Filter by action"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All actions</SelectItem>
                            <SelectItem
                                v-for="option in actions"
                                :key="option.value"
                                :value="option.value"
                                >{{ option.label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                    <Select
                        :model-value="filters.target ?? 'all'"
                        @update:model-value="
                            (value) => pick('target', value as string)
                        "
                    >
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filter by target"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All targets</SelectItem>
                            <SelectItem
                                v-for="option in targets"
                                :key="option.value"
                                :value="option.value"
                                >{{ option.label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                </template>
                <template v-else>
                    <Select
                        :model-value="filters.level ?? 'all'"
                        @update:model-value="
                            (value) => pick('level', value as string)
                        "
                    >
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filter by level"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All levels</SelectItem>
                            <SelectItem
                                v-for="option in levels"
                                :key="option.value"
                                :value="option.value"
                                >{{ option.label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                    <Select
                        :model-value="filters.category ?? 'all'"
                        @update:model-value="
                            (value) => pick('category', value as string)
                        "
                    >
                        <SelectTrigger
                            class="w-full sm:w-44"
                            aria-label="Filter by category"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All categories</SelectItem>
                            <SelectItem
                                v-for="option in categories"
                                :key="option.value"
                                :value="option.value"
                                >{{ option.label }}</SelectItem
                            >
                        </SelectContent>
                    </Select>
                </template>
                <DateFilter
                    :from="filters.from"
                    :to="filters.to"
                    :now="now"
                    custom-description="Show records between these days (both included)."
                    @change="visit"
                />
                <div
                    v-if="filters.tab === 'errors'"
                    class="flex items-center gap-2 text-[13px]"
                >
                    <ActiveSwitch
                        :model-value="filters.critical"
                        label="Critical only"
                        @update:model-value="
                            (value) => visit({ critical: value })
                        "
                    />
                    <span>Critical only</span>
                </div>
            </div>

            <EmptyState
                v-if="page.data.length === 0"
                :icon="ScrollText"
                title="No records"
                description="Nothing matches these filters."
            />
            <div v-else class="relative overflow-x-auto">
                <table
                    v-if="filters.tab === 'activity'"
                    class="w-full min-w-2xl text-left text-[13px]"
                >
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">Time</th>
                            <th :class="heading">Admin</th>
                            <th :class="heading">Action</th>
                            <th :class="heading">Target</th>
                            <th :class="heading">
                                <span class="sr-only">Details</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="row in logs.data"
                            :key="row.id"
                            :class="log?.id === row.id && 'bg-accent/60'"
                        >
                            <td :class="[cell, 'whitespace-nowrap']">
                                {{ when(row.created_at) }}
                            </td>
                            <td :class="[cell, 'whitespace-nowrap']">
                                {{ row.admin_name }}
                            </td>
                            <td :class="[cell, 'font-mono text-xs']">
                                {{ row.action }}
                            </td>
                            <td :class="cell">{{ row.target_label }}</td>
                            <td :class="[cell, 'text-right']">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    :aria-label="`View ${row.action} on ${row.target_label}`"
                                    @click="log = row"
                                >
                                    View
                                </Button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table v-else class="w-full min-w-3xl text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">Level</th>
                            <th :class="heading">Category</th>
                            <th :class="heading">Message</th>
                            <th :class="heading">First seen</th>
                            <th :class="heading">Last seen</th>
                            <th :class="[heading, 'text-right']">Count</th>
                            <th :class="heading">Alert</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="row in errors.data"
                            :key="row.id"
                            :class="error?.id === row.id && 'bg-accent/60'"
                        >
                            <td :class="cell">
                                <StatusBadge
                                    domain="errorLevel"
                                    :status="row.level"
                                />
                            </td>
                            <td :class="cell">{{ row.category }}</td>
                            <td :class="[cell, 'min-w-48']">
                                <button
                                    type="button"
                                    class="rounded-sm text-left hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    @click="error = row"
                                >
                                    {{ row.message }}
                                </button>
                            </td>
                            <td :class="cell">{{ when(row.first_seen) }}</td>
                            <td :class="cell">{{ when(row.last_seen) }}</td>
                            <td :class="[cell, 'text-right tabular-nums']">
                                {{ row.count }}
                            </td>
                            <td :class="cell">
                                {{ row.alert_sent ? 'Sent' : '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="page.data.length > 0" class="border-t border-border">
                <ListPagination :page="page" />
            </div>
        </section>

        <aside
            v-if="open"
            aria-label="Record details"
            class="min-w-0 rounded-lg border border-border bg-card text-[13px] shadow-xs xl:sticky xl:top-4"
        >
            <div
                class="flex items-start justify-between gap-2 border-b border-border p-4"
            >
                <div v-if="log" class="min-w-0">
                    <h2 class="font-mono text-sm font-semibold break-all">
                        {{ log.action }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ when(log.created_at) }} · {{ log.admin_name }} · IP
                        {{ log.ip }}
                    </p>
                </div>
                <div v-else-if="error" class="min-w-0">
                    <h2 class="text-sm font-semibold break-words">
                        {{ error.message }}
                    </h2>
                    <p class="text-xs text-muted-foreground">
                        {{ error.category }} · seen {{ error.count }}
                        {{ error.count === 1 ? 'time' : 'times' }} · read-only
                    </p>
                </div>
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-8 shrink-0"
                    aria-label="Close"
                    @click="
                        log = null;
                        error = null;
                    "
                >
                    <X class="size-4" />
                </Button>
            </div>

            <div v-if="log" class="flex flex-col gap-3 p-4">
                <p>Target: {{ log.target_label }}</p>
                <dl class="flex flex-col gap-2 rounded-md bg-muted p-3">
                    <div
                        v-for="change in changedFields(log)"
                        :key="change.field"
                        class="min-w-0"
                    >
                        <dt class="font-mono text-xs text-muted-foreground">
                            {{ change.field }}
                        </dt>
                        <dd
                            class="font-mono text-xs break-words whitespace-pre-wrap text-danger"
                        >
                            <span class="sr-only">Before: </span>−
                            {{ change.before }}
                        </dd>
                        <dd
                            class="font-mono text-xs break-words whitespace-pre-wrap text-success"
                        >
                            <span class="sr-only">After: </span>+
                            {{ change.after }}
                        </dd>
                    </div>
                </dl>
                <p class="text-xs text-muted-foreground">
                    Entries can't be edited or deleted.
                </p>
            </div>
            <div v-else-if="error" class="flex flex-col gap-3 p-4">
                <dl class="flex flex-col gap-2">
                    <div
                        v-for="(value, key) in error.context"
                        :key="key"
                        class="flex flex-wrap justify-between gap-2"
                    >
                        <dt class="text-muted-foreground">
                            {{ String(key).replace(/_/g, ' ') }}
                        </dt>
                        <dd class="font-mono text-xs break-all">
                            {{ value ?? '—' }}
                        </dd>
                    </div>
                </dl>
                <p class="text-xs text-muted-foreground">
                    No prompts, generated text, passwords, API keys or tokens
                    are stored here.
                </p>
            </div>
        </aside>
    </div>
</template>
