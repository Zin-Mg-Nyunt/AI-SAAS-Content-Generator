<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, ChevronRight, Coins, Trash2, UserCheck } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import UserDialogs from '@/components/admin/UserDialogs.vue';
import UserOverview from '@/components/admin/UserOverview.vue';
import UserRecords from '@/components/admin/UserRecords.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { UserChange, UserDialogAction } from '@/lib/adminUsers';
import {
    USER_DETAIL_TABS,
    applyUserChange,
    canSuspendOrDelete,
    isAdminRole,
    userStatusLabel,
} from '@/lib/adminUsers';
import { detailDate } from '@/lib/contentHistory';
import { useNavTarget } from '@/lib/navigation';
import type { AdminUserDetailPageProps } from '@/types';

/**
 * User Detail (HLD A7, design p12–p17): Overview, Content History (metadata
 * only), Credit Transactions, Account Activity, Admin Actions.
 */
defineOptions({
    layout: { title: 'Users' },
});

const props = defineProps<AdminUserDetailPageProps>();

const navTarget = useNavTarget();
const list = computed(() => navTarget('/admin/users'));
const now = ref<Date | null>(null);
onMounted(() => (now.value = new Date()));

/** The user with the changes accepted on this page. */
const user = ref(props.user);
watch(
    () => props.user,
    (value) => (user.value = value),
);

const suspension = computed(() =>
    user.value.status === 'suspended'
        ? (user.value.suspensions.find((item) => item.ended_at === null) ??
          null)
        : null,
);

function visit(change: Partial<AdminUserDetailPageProps['filters']>): void {
    const filters = { ...props.filters, ...change };
    const query: Record<string, string> = {};

    for (const [key, value] of Object.entries(filters)) {
        if (value && !(key === 'tab' && value === 'overview')) {
            query[key] = value;
        }
    }

    router.get(window.location.pathname, query, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const dialog = ref<{
    user: AdminUserDetailPageProps['user'];
    action: UserDialogAction;
} | null>(null);

function open(action: UserDialogAction): void {
    dialog.value = { user: user.value, action };
}

function applied(_id: number, change: UserChange): void {
    const next = applyUserChange(user.value, change);

    if (next === null) {
        router.visit(list.value.href);

        return;
    }

    if (change.action === 'credits') {
        next.balance += change.amount;
    }

    user.value = next;
}
</script>

<template>
    <Head :title="user.name" />

    <nav aria-label="Breadcrumb" class="-mb-2 text-[13px]">
        <ol class="flex items-center gap-1.5 text-muted-foreground">
            <li>
                <Link
                    v-if="list.available"
                    :href="list.href"
                    class="rounded-sm hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    Users
                </Link>
                <span v-else>Users</span>
            </li>
            <li aria-hidden="true"><ChevronRight class="size-3.5" /></li>
            <li class="truncate text-foreground" aria-current="page">
                {{ user.name }}
            </li>
        </ol>
    </nav>

    <header class="flex flex-col gap-3 lg:flex-row lg:items-center">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold break-words">
                    {{ user.name }}
                </h1>
                <StatusBadge
                    domain="account"
                    :status="user.status"
                    :label="userStatusLabel(user, now !== null)"
                />
                <StatusBadge
                    v-if="isAdminRole(user.role)"
                    domain="account"
                    status="admin"
                />
                <span
                    class="rounded-full border border-border px-2 py-0.5 text-xs text-muted-foreground"
                    >User #{{ user.id }}</span
                >
            </div>
            <p class="text-sm break-all text-muted-foreground">
                {{ user.email }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <Button variant="outline" @click="open('credits')">
                <Coins class="size-4" />Adjust credits
            </Button>
            <template v-if="canSuspendOrDelete(user)">
                <Button
                    v-if="user.status === 'suspended'"
                    variant="outline"
                    @click="open('unsuspend')"
                >
                    <UserCheck class="size-4" />Unsuspend early
                </Button>
                <Button v-else variant="outline" @click="open('suspend')">
                    <Ban class="size-4" />Suspend
                </Button>
                <Button variant="outline" @click="open('delete')">
                    <Trash2 class="size-4" />Delete user
                </Button>
            </template>
        </div>
    </header>

    <div
        v-if="suspension"
        class="flex gap-3 rounded-lg bg-danger-soft p-3 text-[13px] text-danger"
    >
        <Ban class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <div class="min-w-0">
            <p class="font-semibold">
                Suspended by {{ suspension.admin_name }} on
                {{ detailDate(suspension.starts_at, now !== null) }}
            </p>
            <p class="break-words">
                Reason: {{ suspension.reason }}
                {{
                    suspension.ends_at
                        ? `Ends automatically ${detailDate(suspension.ends_at, now !== null)}.`
                        : 'This suspension has no end date.'
                }}
                The user keeps their credits and content.
            </p>
        </div>
    </div>

    <nav
        aria-label="User sections"
        class="flex shrink-0 gap-1 overflow-x-auto overflow-y-hidden border-b border-border"
    >
        <button
            v-for="tab in USER_DETAIL_TABS"
            :key="tab.value"
            type="button"
            class="-mb-px shrink-0 border-b-2 px-3 py-2 text-[13px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset"
            :class="
                filters.tab === tab.value
                    ? 'border-primary text-foreground'
                    : 'border-transparent text-muted-foreground hover:text-foreground'
            "
            :aria-current="filters.tab === tab.value ? 'page' : undefined"
            @click="visit({ tab: tab.value })"
        >
            {{ tab.label }}
        </button>
    </nav>

    <UserOverview
        v-if="filters.tab === 'overview'"
        :user="user"
        :local="now !== null"
    />
    <UserRecords
        v-else
        :filters="filters"
        :generations="generations"
        :transactions="transactions"
        :activity="activity"
        :actions="actions"
        :now="now"
        @filter="visit"
    />

    <UserDialogs :target="dialog" @close="dialog = null" @applied="applied" />
</template>
