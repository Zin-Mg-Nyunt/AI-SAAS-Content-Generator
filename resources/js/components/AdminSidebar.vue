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
import type { NavItem } from '@/types';

/** Admin area: 9 sidebar sections (HLD A7). Items go live in Phases 10–11. */
const adminNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: '/admin',
        icon: LayoutDashboard,
        comingSoon: true,
    },
    { title: 'Users', href: '/admin/users', icon: Users, comingSoon: true },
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
                    <SidebarMenuButton size="lg" as-child>
                        <Link href="/admin">
                            <AppLogo badge="Admin" />
                        </Link>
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
                        as-child
                        tooltip="Back to my workspace"
                        class="h-9 gap-2.5 text-muted-foreground"
                    >
                        <Link :href="dashboard()">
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
