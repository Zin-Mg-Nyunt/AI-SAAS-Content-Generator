<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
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
import { edit as editProfile } from '@/routes/profile';
import { useNavTarget } from '@/lib/navigation';
import type { NavItem } from '@/types';

const navTarget = useNavTarget();
const homeTarget = computed(() => navTarget(dashboard()));

/** User area navigation (HLD A6). Items marked comingSoon go live in later phases. */
const mainNavItems: NavItem[] = [
    { title: 'Dashboard', href: dashboard(), icon: LayoutDashboard },
    {
        title: 'Generate',
        href: '/generate',
        icon: WandSparkles,
        comingSoon: true,
    },
    {
        title: 'Content History',
        href: '/content',
        icon: History,
        comingSoon: true,
    },
    { title: 'My Tones', href: '/tones', icon: Palette, comingSoon: true },
    {
        title: 'Credit & Billing',
        href: '/billing',
        icon: CreditCard,
        comingSoon: true,
    },
    { title: 'Settings', href: editProfile(), icon: Settings },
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
            <SidebarCreditsCard />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
