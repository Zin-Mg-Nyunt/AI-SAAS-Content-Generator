<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    ChevronRight,
    CreditCard,
    LayoutGrid,
    Palette,
    WandSparkles,
} from '@lucide/vue';
import { computed } from 'vue';
import { useNavTarget } from '@/lib/navigation';

/** Row 2 right of the dashboard (HLD U1): link targets are fixed by the HLD. */
type QuickAction = { label: string; href: string; icon: LucideIcon };

const actions: QuickAction[] = [
    { label: 'Generate Content', href: '/generate', icon: WandSparkles },
    /** Opens Generate with the template browser open (wired in A5). */
    {
        label: 'Browse Templates',
        href: '/generate?browse=templates',
        icon: LayoutGrid,
    },
    { label: 'Buy Credits', href: '/billing', icon: CreditCard },
    { label: 'Manage Custom Tones', href: '/tones', icon: Palette },
];

const navTarget = useNavTarget();
const items = computed(() =>
    actions.map((action) => ({ ...action, target: navTarget(action.href) })),
);

const rowClass =
    'flex items-center gap-3 rounded-md px-3 py-2.5 text-sm font-medium transition-colors';
</script>

<template>
    <section
        aria-labelledby="quick-actions-title"
        class="flex min-w-0 flex-col rounded-lg border border-border bg-card shadow-xs"
    >
        <h2
            id="quick-actions-title"
            class="border-b border-border px-5 py-4 text-[15px] font-semibold"
        >
            Quick actions
        </h2>
        <ul class="flex flex-col gap-0.5 p-2">
            <li v-for="item in items" :key="item.label">
                <Link
                    v-if="item.target.available"
                    :href="item.target.href"
                    :class="[
                        rowClass,
                        'hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                    ]"
                >
                    <span
                        class="flex size-7 items-center justify-center rounded-md bg-accent text-accent-foreground"
                    >
                        <component :is="item.icon" class="size-4" />
                    </span>
                    {{ item.label }}
                    <ChevronRight
                        class="ml-auto size-4 text-muted-foreground"
                    />
                </Link>
                <span
                    v-else
                    :class="[rowClass, 'cursor-not-allowed opacity-60']"
                    title="Coming soon"
                    aria-disabled="true"
                >
                    <span
                        class="flex size-7 items-center justify-center rounded-md bg-accent text-accent-foreground"
                    >
                        <component :is="item.icon" class="size-4" />
                    </span>
                    {{ item.label }}
                    <span class="ml-auto text-xs text-muted-foreground"
                        >Soon</span
                    >
                </span>
            </li>
        </ul>
    </section>
</template>
