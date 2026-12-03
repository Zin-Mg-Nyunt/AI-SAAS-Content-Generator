<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight, Inbox, Search } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import MessageDrawer from '@/components/admin/MessageDrawer.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Input } from '@/components/ui/input';
import { useMessageActions } from '@/composables/actions/messages';
import { withoutMessageParam } from '@/lib/adminDashboard';
import { historyDate } from '@/lib/contentHistory';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { useNavTarget } from '@/lib/navigation';
import type {
    AdminMessagesPageProps,
    ContactMessage,
    ContactMessageStatus,
} from '@/types';

/**
 * Contact Messages (HLD A7, design p4–p5): All / New / Read, search by name,
 * email or subject, newest first, 20 per page. Opening a message marks it
 * Read; "Mark as New" puts it back.
 */
defineOptions({
    layout: { title: 'Contact Messages' },
});

const props = defineProps<AdminMessagesPageProps>();

const page = usePage();
const actions = useMessageActions();
const navTarget = useNavTarget();
const dashboard = computed(() => navTarget('/admin'));

const now = ref<Date | null>(null);

/** Status changes made on this page (Stage D: the reload carries them). */
const changed = ref(new Map<number, ContactMessageStatus>());
const withChange = (message: ContactMessage): ContactMessage => ({
    ...message,
    status: changed.value.get(message.id) ?? message.status,
});
const rows = computed(() => props.messages.data.map(withChange));

/** The message from the URL; kept after closing so the New count stays right. */
const linked = props.openMessage;

/** The New count follows the changes made here. */
const newCount = computed(() => {
    const known = new Map<number, ContactMessage>();

    for (const message of [...props.messages.data, linked]) {
        if (message) {
            known.set(message.id, message);
        }
    }

    let count = props.counts.new;

    for (const message of known.values()) {
        const status = changed.value.get(message.id);

        if (status && status !== message.status) {
            count += status === 'new' ? 1 : -1;
        }
    }

    return count;
});

const tabs = computed(() => [
    { value: null, label: 'All', count: props.counts.all },
    { value: 'new' as const, label: 'New', count: newCount.value },
    { value: 'read' as const, label: 'Read', count: null },
]);

// --- Filters ------------------------------------------------------------------

const search = ref(props.filters.q ?? '');
let timer: ReturnType<typeof setTimeout> | null = null;

function visit(status: ContactMessageStatus | null, q: string): void {
    const query: Record<string, string> = {};

    if (status) {
        query.status = status;
    }

    if (q.trim()) {
        query.q = q.trim();
    }

    router.get(window.location.pathname, query, {
        only: ['messages', 'filters', 'counts'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

watch(search, (value) => {
    if (timer !== null) {
        clearTimeout(timer);
    }

    timer = setTimeout(() => {
        if ((props.filters.q ?? '') !== value.trim()) {
            visit(props.filters.status, value);
        }
    }, 300);
});

onBeforeUnmount(() => {
    if (timer !== null) {
        clearTimeout(timer);
    }
});

// --- Detail drawer -------------------------------------------------------------

const open = ref<ContactMessage | null>(null);
const shown = computed(() => (open.value ? withChange(open.value) : null));
const saving = ref(false);

async function setStatus(
    message: ContactMessage,
    status: ContactMessageStatus,
): Promise<void> {
    saving.value = true;
    const result = await actions.setStatus(message.id, status);
    saving.value = false;

    if (!result.ok) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });

        return;
    }

    changed.value = new Map(changed.value).set(message.id, status);
}

function openMessage(message: ContactMessage): void {
    open.value = message;

    if (withChange(message).status === 'new') {
        void setStatus(message, 'read');
    }
}

/** A client-side URL change only: no request and no new history entry. */
function closeMessage(): void {
    open.value = null;

    const current = page.url;
    const url = withoutMessageParam(current);

    if (new URL(current, 'http://localhost').searchParams.has('message')) {
        router.replace({
            url,
            props: (currentProps) => ({ ...currentProps, openMessage: null }),
            preserveState: true,
            preserveScroll: true,
        });
    }
}

onMounted(() => {
    now.value = new Date();

    if (props.openMessage) {
        openMessage(props.openMessage);
    }
});
</script>

<template>
    <Head title="Contact Messages" />

    <nav aria-label="Breadcrumb" class="-mb-2 text-[13px]">
        <ol class="flex items-center gap-1.5 text-muted-foreground">
            <li>
                <Link
                    v-if="dashboard.available"
                    :href="dashboard.href"
                    class="rounded-sm hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    Dashboard
                </Link>
                <span v-else>Dashboard</span>
            </li>
            <li aria-hidden="true"><ChevronRight class="size-3.5" /></li>
            <li class="text-foreground" aria-current="page">
                Contact Messages
            </li>
        </ol>
    </nav>

    <PageHeader
        title="Contact Messages"
        description="Messages from the landing page contact form. Replies open in your own email app."
    />

    <section
        aria-label="Messages"
        class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-col gap-3 border-b border-border p-3 sm:flex-row sm:items-center sm:p-4"
        >
            <div
                class="flex gap-1 rounded-lg bg-muted p-1"
                role="group"
                aria-label="Status"
            >
                <button
                    v-for="tab in tabs"
                    :key="tab.label"
                    type="button"
                    class="inline-flex h-8 flex-1 items-center justify-center gap-1.5 rounded-md px-3 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        filters.status === tab.value
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="filters.status === tab.value"
                    @click="visit(tab.value, search)"
                >
                    {{ tab.label }}
                    <span
                        v-if="tab.count !== null"
                        class="text-xs text-subtle-foreground tabular-nums"
                        >{{ tab.count }}</span
                    >
                </button>
            </div>
            <div class="relative min-w-0 sm:w-80">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="search"
                    type="search"
                    class="pl-9"
                    placeholder="Search name, email or subject"
                    aria-label="Search name, email or subject"
                />
            </div>
        </div>

        <EmptyState
            v-if="rows.length === 0"
            :icon="Inbox"
            :title="counts.all === 0 ? 'No messages yet' : 'No results'"
            :description="
                counts.all === 0
                    ? 'Messages from the contact form appear here.'
                    : 'No messages match this search or status.'
            "
        />

        <template v-else>
            <!-- One list: columns on wide screens, stacked below. -->
            <ul class="divide-y divide-border">
                <li v-for="row in rows" :key="row.id">
                    <button
                        type="button"
                        class="grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-4 py-3 text-left text-[13px] hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset xl:grid-cols-[4rem_8rem_14rem_minmax(0,1fr)_minmax(0,1.2fr)_8rem]"
                        :class="open?.id === row.id && 'bg-accent/60'"
                        @click="openMessage(row)"
                    >
                        <StatusBadge
                            domain="message"
                            :status="row.status"
                            class="order-2 justify-self-end xl:order-none xl:justify-self-start"
                        />
                        <span
                            class="order-1 truncate font-semibold xl:order-none"
                            >{{ row.name }}</span
                        >
                        <span
                            class="order-3 col-span-2 truncate text-muted-foreground xl:order-none xl:col-span-1"
                            >{{ row.email }}</span
                        >
                        <span
                            class="order-4 col-span-2 truncate xl:order-none xl:col-span-1"
                            :class="row.status === 'new' && 'font-semibold'"
                            >{{ row.subject }}</span
                        >
                        <span
                            class="order-5 col-span-2 truncate text-muted-foreground xl:order-none xl:col-span-1"
                            >{{ row.message }}</span
                        >
                        <span
                            class="order-6 col-span-2 text-xs whitespace-nowrap text-muted-foreground tabular-nums xl:order-none xl:col-span-1 xl:text-right"
                            >{{ historyDate(row.created_at, now) }}</span
                        >
                    </button>
                </li>
            </ul>
            <div class="border-t border-border">
                <ListPagination :page="messages" />
            </div>
        </template>
    </section>

    <MessageDrawer
        :message="shown"
        :local="now !== null"
        :saving="saving"
        @close="closeMessage"
        @mark-new="(isNew) => open && setStatus(open, isNew ? 'new' : 'read')"
    />
</template>
