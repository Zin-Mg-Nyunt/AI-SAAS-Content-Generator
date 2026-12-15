<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    CreditCard,
    History,
    LayoutDashboard,
    Palette,
    Settings,
    WandSparkles,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import SidebarCreditsCard from '@/components/SidebarCreditsCard.vue';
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
import { isAdminRole } from '@/lib/adminUsers';
import { useNavTarget } from '@/lib/navigation';
import type { NavItem } from '@/types';

const navTarget = useNavTarget();
const homeTarget = computed(() => navTarget(dashboard()));

/** The superadmin uses the user area too (G-21); this is the way back to /admin. */
const page = usePage();
const isAdmin = computed(() =>
    isAdminRole(page.props.auth.user?.role ?? 'user'),
);
const adminTarget = computed(() => navTarget('/admin'));

/** User area navigation (HLD A6). */
const mainNavItems: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
    {
        title: 'Generate',
        href: '/generate',
        icon: WandSparkles,
    },
    {
        title: 'Content History',
        href: '/content',
        icon: History,
    },
    { title: 'My Tones', href: '/tones', icon: Palette },
    {
        title: 'Credit & Billing',
        href: '/billing',
        icon: CreditCard,
    },
    { title: 'Settings', href: '/settings', icon: Settings },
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
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                    <SidebarMenuButton v-else size="lg" as="div">
                        <AppLogo />
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter class="px-3 pb-4">
            <SidebarMenu v-if="isAdmin">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        v-if="!adminTarget.available"
                        tooltip="Admin area"
                        aria-disabled="true"
                        class="h-9 gap-2.5 text-muted-foreground"
                    >
                        <ArrowRight />
                        <span>Admin area</span>
                    </SidebarMenuButton>
                    <SidebarMenuButton
                        v-else
                        as-child
                        tooltip="Admin area"
                        class="h-9 gap-2.5 text-muted-foreground"
                    >
                        <Link
                            :href="adminTarget.href"
                            data-test="admin-area-link"
                        >
                            <ArrowRight />
                            <span>Admin area</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarCreditsCard />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
