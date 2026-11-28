<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import GenerationTracker from '@/components/generate/GenerationTracker.vue';
import MaintenanceBanner from '@/components/MaintenanceBanner.vue';
import { Toaster } from '@/components/ui/sonner';
import VerifyEmailBanner from '@/components/VerifyEmailBanner.vue';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { BreadcrumbItem } from '@/types';

type Props = {
    title?: string;
    breadcrumbs?: BreadcrumbItem[];
};

const page = usePage();
const user = computed(() => page.props.auth.user);
const maintenance = computed(() => page.props.maintenance);

withDefaults(defineProps<Props>(), {
    title: undefined,
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader :title="title" :breadcrumbs="breadcrumbs" />
            <!-- User-page banners (HLD A6): maintenance, then email verification. -->
            <MaintenanceBanner
                v-if="maintenance?.enabled"
                :message="maintenance.message"
            />
            <VerifyEmailBanner
                v-if="user && !user.email_verified_at"
                :email="user.email"
            />
            <!-- Content: max 1240px; padding 28/32/48 desktop, 24 tablet, 16 mobile. -->
            <div
                class="mx-auto flex w-full max-w-310 flex-1 flex-col gap-6 px-4 pt-4 pb-8 sm:px-6 sm:pt-6 lg:px-8 lg:pt-7 lg:pb-12"
            >
                <slot />
            </div>
        </AppContent>
        <Toaster />
        <!-- App-level generation tracker (HLD C6.3, C6.4): background checks and notices. -->
        <GenerationTracker v-if="user" />
    </AppShell>
</template>
