<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    title?: string;
    breadcrumbs?: BreadcrumbItem[];
};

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
            <!-- Content: max 1240px; padding 28/32/48 desktop, 24 tablet, 16 mobile. -->
            <div
                class="mx-auto flex w-full max-w-310 flex-1 flex-col gap-6 px-4 pt-4 pb-8 sm:px-6 sm:pt-6 lg:px-8 lg:pt-7 lg:pb-12"
            >
                <slot />
            </div>
        </AppContent>
        <Toaster />
    </AppShell>
</template>
