<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Ban,
    Coins,
    Ellipsis,
    Search,
    ShieldCheck,
    Trash2,
    UserCheck,
    UserRound,
    Users as UsersIcon,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import UserDialogs from '@/components/admin/UserDialogs.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import type { UserChange, UserDialogAction } from '@/lib/adminUsers';
import {
    USER_STATUS_TABS,
    applyUserChange,
    canSuspendOrDelete,
    isAdminRole,
    signInLabel,
    userStatusLabel,
} from '@/lib/adminUsers';
import { detailDate } from '@/lib/contentHistory';
import { useNavTarget } from '@/lib/navigation';
import type { AccountStatus, AdminUserRow, AdminUsersPageProps } from '@/types';

/**
 * Users (HLD A7, design p6–p7): search by name or email, status filter,
 * 20 per page, row actions. Admins get no Suspend or Delete (G-23).
 */
defineOptions({
    layout: { title: 'Users' },
});

const props = defineProps<AdminUsersPageProps>();

const navTarget = useNavTarget();
const now = ref<Date | null>(null);

/** Accepted changes made on this page; null means deleted. */
const changed = ref(new Map<number, AdminUserRow | null>());
watch(
    () => props.users,
    () => (changed.value = new Map()),
);
const rows = computed(() =>
    props.users.data
        .map((user) =>
            changed.value.has(user.id) ? changed.value.get(user.id)! : user,
        )
        .filter((user): user is AdminUserRow => user !== null),
);

const search = ref(props.filters.q ?? '');
let timer: ReturnType<typeof setTimeout> | null = null;

function visit(status: AccountStatus | null, q: string): void {
    const query: Record<string, string> = {};

    if (status) {
        query.status = status;
    }

    if (q.trim()) {
        query.q = q.trim();
    }

    router.get(window.location.pathname, query, {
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

onMounted(() => (now.value = new Date()));
onBeforeUnmount(() => {
    if (timer !== null) {
        clearTimeout(timer);
    }
});

const dialog = ref<{ user: AdminUserRow; action: UserDialogAction } | null>(
    null,
);

function openDialog(user: AdminUserRow, action: UserDialogAction): void {
    // After the menu has closed, so focus moves into the dialog.
    setTimeout(() => (dialog.value = { user, action }));
}

function applied(id: number, change: UserChange): void {
    const user = rows.value.find((row) => row.id === id);

    if (user) {
        changed.value = new Map(changed.value).set(
            id,
            applyUserChange(user, change),
        );
    }
}

const detail = (user: AdminUserRow) => navTarget(`/admin/users/${user.id}`);

const initials = (name: string) =>
    name
        .split(' ')
        .map((part) => part[0])
        .slice(0, 2)
        .join('');

const heading =
    'px-3 py-2.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase';
</script>

<template>
    <Head title="Users" />

    <PageHeader
        title="Users"
        :description="`${total.toLocaleString('en-US')} accounts. Admins can't see anyone's prompts or generated content.`"
    />

    <section
        aria-label="Users"
        class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex flex-col gap-3 border-b border-border p-3 sm:p-4 lg:flex-row lg:items-center"
        >
            <div class="relative min-w-0 flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <Input
                    v-model="search"
                    type="search"
                    class="pl-9"
                    placeholder="Search by name or email"
                    aria-label="Search by name or email"
                />
            </div>
            <div
                class="flex flex-wrap gap-1 rounded-lg bg-muted p-1"
                role="group"
                aria-label="Status"
            >
                <button
                    v-for="tab in USER_STATUS_TABS"
                    :key="tab.label"
                    type="button"
                    class="h-8 flex-1 rounded-md px-3 text-[13px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="
                        filters.status === tab.value
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="filters.status === tab.value"
                    @click="visit(tab.value, search)"
                >
                    {{ tab.label }}
                </button>
            </div>
        </div>

        <EmptyState
            v-if="rows.length === 0"
            :icon="UsersIcon"
            title="No users found"
            description="No accounts match this search or status."
        />

        <template v-else>
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-3xl text-left text-[13px]">
                    <thead class="bg-muted/60">
                        <tr>
                            <th :class="heading">User</th>
                            <th :class="heading">Status</th>
                            <th :class="heading">Role</th>
                            <th :class="heading">Sign-in</th>
                            <th :class="[heading, 'text-right']">Available</th>
                            <th :class="[heading, 'text-right']">
                                Generations
                            </th>
                            <th :class="heading">Joined</th>
                            <th :class="heading">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="user in rows" :key="user.id">
                            <td class="px-3 py-2.5">
                                <div class="flex items-center gap-2.5">
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-semibold text-accent-foreground"
                                        aria-hidden="true"
                                        >{{ initials(user.name) }}</span
                                    >
                                    <div class="max-w-56 min-w-0">
                                        <p class="truncate font-medium">
                                            <component
                                                :is="
                                                    detail(user).available
                                                        ? Link
                                                        : 'span'
                                                "
                                                :href="detail(user).href"
                                                class="rounded-sm hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                >{{ user.name }}</component
                                            >
                                            <span
                                                v-if="
                                                    user.id ===
                                                    $page.props.auth.user?.id
                                                "
                                                class="font-normal text-muted-foreground"
                                            >
                                                (you)</span
                                            >
                                        </p>
                                        <p
                                            class="truncate text-xs text-muted-foreground"
                                        >
                                            {{ user.email }}
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-3 py-2.5">
                                <StatusBadge
                                    domain="account"
                                    :status="user.status"
                                    :label="userStatusLabel(user, now !== null)"
                                />
                            </td>
                            <td class="px-3 py-2.5">
                                <span
                                    v-if="isAdminRole(user.role)"
                                    class="inline-flex items-center gap-1 rounded-full border border-border px-2 py-0.5 text-xs"
                                >
                                    <ShieldCheck
                                        class="size-3"
                                        aria-hidden="true"
                                    />Admin
                                </span>
                                <span v-else>User</span>
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                {{
                                    signInLabel(
                                        user.sign_in_methods,
                                        user.two_factor_enabled,
                                    )
                                }}
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ user.available_credits }}
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums">
                                {{ user.generations_count }}
                            </td>
                            <td class="px-3 py-2.5 whitespace-nowrap">
                                {{
                                    detailDate(
                                        user.created_at,
                                        now !== null,
                                    ).split(',')[0]
                                }}
                            </td>
                            <td class="px-3 py-2.5 text-right">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            class="size-8"
                                            :aria-label="`Actions for ${user.name}`"
                                        >
                                            <Ellipsis class="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        class="w-48"
                                    >
                                        <DropdownMenuItem
                                            :disabled="!detail(user).available"
                                            @select="
                                                router.visit(detail(user).href)
                                            "
                                        >
                                            <UserRound class="size-4" />
                                            View details
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            @select="
                                                openDialog(user, 'credits')
                                            "
                                        >
                                            <Coins class="size-4" />
                                            Adjust credits…
                                        </DropdownMenuItem>
                                        <template
                                            v-if="canSuspendOrDelete(user)"
                                        >
                                            <DropdownMenuItem
                                                v-if="
                                                    user.status === 'suspended'
                                                "
                                                @select="
                                                    openDialog(
                                                        user,
                                                        'unsuspend',
                                                    )
                                                "
                                            >
                                                <UserCheck class="size-4" />
                                                Unsuspend…
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-else
                                                @select="
                                                    openDialog(user, 'suspend')
                                                "
                                            >
                                                <Ban class="size-4" />
                                                Suspend…
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                variant="destructive"
                                                @select="
                                                    openDialog(user, 'delete')
                                                "
                                            >
                                                <Trash2 class="size-4" />
                                                Delete user…
                                            </DropdownMenuItem>
                                        </template>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="border-t border-border">
                <ListPagination :page="users" />
            </div>
        </template>
    </section>

    <UserDialogs :target="dialog" @close="dialog = null" @applied="applied" />
</template>
