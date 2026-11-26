<script setup lang="ts">
import type { LucideIcon } from '@lucide/vue';
import { Lock, Mail, Palette, ShieldCheck, Trash2, User } from '@lucide/vue';
import { nextTick, onMounted, ref, watch } from 'vue';
import type { SettingsTabInfo } from '@/lib/settings';
import { cn } from '@/lib/utils';
import type { SettingsTab } from '@/types';

/**
 * Tab list: a side list on wide screens, a scrollable row on phones (design p6).
 * On phones the active tab is scrolled to the middle of the row; the row's
 * scrollbar is hidden (swipe and keyboard scrolling still work).
 */
const props = defineProps<{
    tabs: SettingsTabInfo[];
    active: SettingsTab;
}>();

const emit = defineEmits<{
    select: [tab: SettingsTab];
}>();

const icons: Record<SettingsTab, LucideIcon> = {
    profile: User,
    email: Mail,
    password: Lock,
    appearance: Palette,
    'two-factor': ShieldCheck,
    'delete-account': Trash2,
};

const list = ref<HTMLUListElement | null>(null);

/**
 * Scrolls the row (never the page) so the active tab is centred. Only acts when
 * the row overflows, i.e. on phones; the wide-screen list doesn't scroll.
 */
function centreActive(smooth: boolean): void {
    const row = list.value;
    const button = row?.querySelector<HTMLElement>('[aria-current="page"]');

    if (!row || !button || row.scrollWidth <= row.clientWidth) {
        return;
    }

    const rowRect = row.getBoundingClientRect();
    const buttonRect = button.getBoundingClientRect();
    const left =
        row.scrollLeft +
        (buttonRect.left - rowRect.left) -
        (row.clientWidth - buttonRect.width) / 2;
    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    row.scrollTo({
        left,
        behavior: smooth && !reduceMotion ? 'smooth' : 'auto',
    });
}

onMounted(() => centreActive(false));

watch(
    () => props.active,
    async () => {
        await nextTick();
        centreActive(true);
    },
);
</script>

<template>
    <nav aria-label="Settings sections" class="min-w-0">
        <ul
            ref="list"
            class="-mx-1 flex [scrollbar-width:none] gap-1 overflow-x-auto px-1 pb-1 md:mx-0 md:flex-col md:overflow-visible md:px-0 md:pb-0 [&::-webkit-scrollbar]:hidden"
        >
            <li v-for="tab in tabs" :key="tab.id" class="shrink-0">
                <button
                    type="button"
                    :aria-current="tab.id === active ? 'page' : undefined"
                    :class="
                        cn(
                            'flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                            tab.id === active
                                ? 'bg-accent text-foreground'
                                : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground',
                            tab.danger && 'text-danger hover:text-danger',
                        )
                    "
                    @click="emit('select', tab.id)"
                >
                    <component
                        :is="icons[tab.id]"
                        class="size-4"
                        aria-hidden="true"
                    />
                    {{ tab.label }}
                </button>
            </li>
        </ul>
    </nav>
</template>
