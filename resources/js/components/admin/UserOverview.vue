<script setup lang="ts">
import { Lock } from '@lucide/vue';
import { computed } from 'vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { isAdminRole, signInLabel } from '@/lib/adminUsers';
import { detailDate } from '@/lib/contentHistory';
import type { AdminUserDetail, Suspension } from '@/types';

/** User Detail → Overview (design p12). Counts and account facts only. */
const props = defineProps<{
    user: AdminUserDetail;
    local: boolean;
}>();

const date = (iso: string) => detailDate(iso, props.local).split(',')[0];

const cards = computed(() => [
    {
        label: 'Available credits',
        value: props.user.available_credits,
        note: `Balance ${props.user.balance} · reserved ${props.user.reserved}`,
    },
    {
        label: 'Credits purchased',
        value: props.user.purchased_credits,
        note: `${props.user.paid_payments} Paid · ${props.user.failed_payments} Failed`,
    },
    {
        label: 'Generations',
        value: props.user.generations_count,
        note: `Completed · ${props.user.incomplete_count} incomplete · ${props.user.failed_count} failed`,
    },
    {
        label: 'Custom tones',
        value: props.user.custom_tones_count,
        note: 'Count only',
    },
]);

const facts = computed(() => [
    {
        term: 'Email',
        value: `${props.user.email} · ${props.user.email_verified ? 'Verified' : 'Not verified'}`,
    },
    { term: 'Role', value: isAdminRole(props.user.role) ? 'Admin' : 'User' },
    {
        term: 'Sign-in methods',
        value: signInLabel(
            props.user.sign_in_methods,
            props.user.two_factor_enabled,
        ),
    },
    {
        term: 'Signup bonus',
        value: props.user.signup_bonus_at
            ? `Granted ${date(props.user.signup_bonus_at)}`
            : 'Not granted',
    },
    { term: 'Joined', value: date(props.user.created_at) },
    {
        term: 'Last login',
        value: props.user.last_login
            ? `${detailDate(props.user.last_login.at, props.local)} · ${props.user.last_login.ip}`
            : 'Never',
    },
    {
        term: 'Theme',
        value: props.user.theme[0].toUpperCase() + props.user.theme.slice(1),
    },
    {
        term: 'Active generation',
        value: props.user.has_active_generation ? 'In progress' : 'None',
    },
]);

function suspensionTag(suspension: Suspension): string {
    const days = suspension.ends_at
        ? Math.round(
              (Date.parse(suspension.ends_at) -
                  Date.parse(suspension.starts_at)) /
                  86_400_000,
          )
        : null;
    const length =
        days === null ? 'permanent' : `${days} ${days === 1 ? 'day' : 'days'}`;
    const state = suspension.ended_at === null ? 'Active' : 'Ended';

    return `${state} · ${length}`;
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div
                v-for="card in cards"
                :key="card.label"
                class="rounded-lg border border-border bg-card p-4 shadow-xs"
            >
                <dt class="text-[13px] text-muted-foreground">
                    {{ card.label }}
                </dt>
                <dd class="text-2xl font-semibold tabular-nums">
                    {{ card.value }}
                </dd>
                <dd class="text-xs text-muted-foreground">{{ card.note }}</dd>
            </div>
        </dl>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <section
                class="rounded-lg border border-border bg-card shadow-xs"
                aria-labelledby="account-heading"
            >
                <h2
                    id="account-heading"
                    class="border-b border-border p-4 text-[15px] font-semibold"
                >
                    Account
                </h2>
                <dl
                    class="grid grid-cols-1 gap-3 p-4 text-[13px] sm:grid-cols-2"
                >
                    <div v-for="fact in facts" :key="fact.term" class="min-w-0">
                        <dt class="text-xs text-muted-foreground">
                            {{ fact.term }}
                        </dt>
                        <dd class="break-words">{{ fact.value }}</dd>
                    </div>
                </dl>
            </section>

            <section
                class="rounded-lg border border-border bg-card shadow-xs"
                aria-labelledby="suspensions-heading"
            >
                <h2
                    id="suspensions-heading"
                    class="border-b border-border p-4 text-[15px] font-semibold"
                >
                    Suspension history
                </h2>
                <p
                    v-if="user.suspensions.length === 0"
                    class="p-4 text-[13px] text-muted-foreground"
                >
                    Never suspended.
                </p>
                <ul v-else class="divide-y divide-border">
                    <li
                        v-for="suspension in user.suspensions"
                        :key="suspension.id"
                        class="flex flex-col gap-1 p-4 text-[13px]"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <StatusBadge
                                domain="account"
                                :status="
                                    suspension.ended_at === null
                                        ? 'suspended'
                                        : 'ended'
                                "
                                :label="suspensionTag(suspension)"
                            />
                            <span class="text-xs text-muted-foreground">
                                {{ date(suspension.starts_at) }} →
                                {{
                                    suspension.ends_at
                                        ? date(suspension.ends_at)
                                        : 'no end'
                                }}
                            </span>
                        </div>
                        <p class="break-words">{{ suspension.reason }}</p>
                        <p class="text-xs text-muted-foreground">
                            by {{ suspension.admin_name
                            }}<template v-if="suspension.end_reason">
                                · ended: {{ suspension.end_reason }}</template
                            >
                        </p>
                    </li>
                </ul>
            </section>
        </div>

        <p
            class="flex gap-2 rounded-lg border border-border bg-card p-3 text-[13px] text-muted-foreground"
        >
            <Lock class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            Privacy: prompts, generated text and custom tone samples are never
            shown to admins. Content History shows operational metadata only.
        </p>
    </div>
</template>
