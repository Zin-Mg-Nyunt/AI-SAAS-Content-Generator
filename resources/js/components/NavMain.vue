<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useNavTarget } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const props = defineProps<{
    items: NavItem[];
}>();

const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
const navTarget = useNavTarget();

const resolvedItems = computed(() =>
    props.items.map((item) => ({
        item,
        target: navTarget(item.href, item.comingSoon),
    })),
);
</script>

<template>
    <SidebarGroup class="px-3 py-0">
        <SidebarMenu class="gap-1">
            <SidebarMenuItem
                v-for="{ item, target } in resolvedItems"
                :key="item.title"
            >
                <SidebarMenuButton
                    v-if="!target.available"
                    :tooltip="`${item.title} (coming soon)`"
                    aria-disabled="true"
                    class="h-9 gap-2.5"
                >
                    <component :is="item.icon" />
                    <span>{{ item.title }}</span>
                </SidebarMenuButton>
                <SidebarMenuButton
                    v-else
                    as-child
                    :is-active="
                        isCurrentUrl(target.href) ||
                        (item.activeOnChildren &&
                            isCurrentOrParentUrl(`${toUrl(target.href)}/`)) ||
                        (item.activeFor ?? []).some((href) =>
                            isCurrentUrl(navTarget(href).href),
                        )
                    "
                    :tooltip="item.title"
                    class="h-9 gap-2.5"
                >
                    <Link :href="target.href">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
