<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowLeftRight,
    Bot,
    LayoutDashboard,
    LayoutTemplate,
    Package,
    Palette,
    ScrollText,
    Settings,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { useNavTarget } from '@/lib/navigation';
import type { NavItem } from '@/types';

const navTarget = useNavTarget();
const homeTarget = computed(() => navTarget('/admin', true));
const workspaceTarget = computed(() => navTarget(dashboard()));

/** Admin area: 9 sidebar sections (HLD A7). Items go live in Phases 10–11. */
const adminNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: '/admin',
        icon: LayoutDashboard,
        comingSoon: true,
        // Contact Messages is a Dashboard sub-page, not a sidebar section.
        activeFor: ['/admin/messages'],
    },
    {
        title: 'Users',
        href: '/admin/users',
        icon: Users,
        comingSoon: true,
        activeOnChildren: true,
    },
    {
        title: 'Templates',
        href: '/admin/templates',
        icon: LayoutTemplate,
        comingSoon: true,
    },
    { title: 'Tones', href: '/admin/tones', icon: Palette, comingSoon: true },
    {
        title: 'Credit Packages',
        href: '/admin/packages',
        icon: Package,
        comingSoon: true,
    },
    {
        title: 'Transactions',
        href: '/admin/transactions',
        icon: ArrowLeftRight,
        comingSoon: true,
    },
    {
        title: 'AI Providers',
        href: '/admin/providers',
        icon: Bot,
        comingSoon: true,
    },
    {
        title: 'Activity Logs',
        href: '/admin/activity-logs',
        icon: ScrollText,
        comingSoon: true,
    },
    {
        title: 'Settings',
        href: '/admin/settings',
        icon: Settings,
        comingSoon: true,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar">
        <SidebarHeader class="px-3 py-4">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        v-if="homeTarget.available"
                        size="lg"
                        as-child
                    >
                        <Link :href="homeTarget.href">
                            <AppLogo badge="Admin" />
                        </Link>
                    </SidebarMenuButton>
                    <SidebarMenuButton v-else size="lg" as="div">
                        <AppLogo badge="Admin" />
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="adminNavItems" />
        </SidebarContent>

        <SidebarFooter class="px-3 pb-4">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        v-if="!workspaceTarget.available"
                        tooltip="Back to my workspace"
                        aria-disabled="true"
                        class="h-9 gap-2.5 text-muted-foreground"
                    >
                        <ArrowLeft />
                        <span>Back to my workspace</span>
                    </SidebarMenuButton>
                    <SidebarMenuButton
                        v-else
                        as-child
                        tooltip="Back to my workspace"
                        class="h-9 gap-2.5 text-muted-foreground"
                    >
                        <Link :href="workspaceTarget.href">
                            <ArrowLeft />
                            <span>Back to my workspace</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
