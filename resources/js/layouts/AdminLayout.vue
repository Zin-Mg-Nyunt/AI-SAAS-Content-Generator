<script setup lang="ts">
import AdminSidebar from '@/components/AdminSidebar.vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

/** Admin area shell (Design System: AdminLayout.vue). Same anatomy as the user shell, 1320px content. */
const { title = undefined, breadcrumbs = [] } = defineProps<{
    title?: string;
    breadcrumbs?: BreadcrumbItem[];
}>();
</script>

<template>
    <AppShell variant="sidebar">
        <AdminSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader
                variant="admin"
                :title="title"
                :breadcrumbs="breadcrumbs"
            />
            <div
                class="mx-auto flex w-full max-w-330 flex-1 flex-col gap-6 px-4 pt-4 pb-8 sm:px-6 sm:pt-6 lg:px-8 lg:pt-7 lg:pb-12"
            >
                <slot />
            </div>
        </AppContent>
        <Toaster />
    </AppShell>
</template>
