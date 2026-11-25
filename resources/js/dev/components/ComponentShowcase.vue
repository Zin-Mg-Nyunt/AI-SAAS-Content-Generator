<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Coins, FileText, Sparkles, WandSparkles } from '@lucide/vue';
import { toast } from 'vue-sonner';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import StatCard from '@/components/StatCard.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { statusCatalog } from '@/lib/statuses';
import type { StatusDomain } from '@/lib/statuses';

/** Preview-only: showcase of the shared components in either shell (D-012). */
defineProps<{
    shell: 'user' | 'admin';
}>();

const domains = Object.keys(statusCatalog) as StatusDomain[];

function showErrorToast(): void {
    toast.error('Generation failed', {
        description: 'No credit was used. Please try again.',
        duration: ERROR_TOAST_DURATION_MS,
    });
}
</script>

<template>
    <div class="flex flex-col gap-6" data-preview-only="__PREVIEW_ONLY__">
        <PageHeader
            title="Components"
            :description="`Shared components rendered in the ${shell} shell. Local environment only.`"
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <Link
                        :href="
                            shell === 'user'
                                ? '/dev/ui/admin/components?as=admin'
                                : '/dev/ui/components?as=user'
                        "
                    >
                        Open in {{ shell === 'user' ? 'admin' : 'user' }} shell
                    </Link>
                </Button>
                <Button>
                    <WandSparkles class="size-4" />
                    Generate · 1 credit
                </Button>
            </template>
        </PageHeader>

        <section class="grid gap-4 sm:grid-cols-3">
            <StatCard
                label="Available Credits"
                :value="37"
                :icon="Coins"
                helper="Balance minus reserved"
                href="/dev/ui"
            />
            <StatCard
                label="Total Generations"
                :value="1284"
                :icon="Sparkles"
                helper="Completed, all time"
            />
            <StatCard
                label="Total Revenue (USD)"
                value="$19.99"
                helper="Paid payments in range"
            />
        </section>

        <section
            class="flex flex-col gap-4 rounded-lg border border-border bg-card p-5"
        >
            <h2 class="text-[15px] font-semibold">Status badges</h2>
            <div
                v-for="domain in domains"
                :key="domain"
                class="flex flex-col gap-2 sm:flex-row sm:items-center"
            >
                <span
                    class="w-32 shrink-0 text-xs font-semibold tracking-wide text-subtle-foreground uppercase"
                >
                    {{ domain }}
                </span>
                <div class="flex flex-wrap gap-2">
                    <StatusBadge
                        v-for="status in Object.keys(statusCatalog[domain])"
                        :key="status"
                        :domain="domain"
                        :status="status"
                    />
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span
                    class="w-32 shrink-0 text-xs font-semibold tracking-wide text-subtle-foreground uppercase"
                >
                    With detail
                </span>
                <StatusBadge
                    domain="account"
                    status="suspended"
                    label="Suspended · 7 days"
                />
            </div>
        </section>

        <section class="rounded-lg border border-border bg-card">
            <EmptyState
                title="No content yet"
                description="Your completed generations appear here."
                :icon="FileText"
            >
                <Button>Generate content</Button>
            </EmptyState>
        </section>

        <section
            class="flex flex-wrap gap-2 rounded-lg border border-border bg-card p-5"
        >
            <h2 class="w-full text-[15px] font-semibold">Toasts</h2>
            <Button
                variant="outline"
                @click="toast.success('Email verified. 20 credits added')"
            >
                Success (5 s)
            </Button>
            <Button
                variant="outline"
                @click="
                    toast.info(
                        'Your last generation didn\'t complete. No credit was used.',
                    )
                "
            >
                Info (5 s)
            </Button>
            <Button
                variant="outline"
                @click="toast.warning('Verify your email to buy credits')"
            >
                Warning (5 s)
            </Button>
            <Button variant="outline" @click="showErrorToast">
                Error (8 s)
            </Button>
        </section>

        <p lang="my" class="text-[15px]">
            မင်္ဂလာပါ။ သင့်လုပ်ငန်းအတွက် အကြောင်းအရာများကို မိနစ်ပိုင်းအတွင်း
            ရေးသားပါ။
        </p>
    </div>
</template>
