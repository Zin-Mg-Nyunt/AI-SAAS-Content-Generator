<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';

/** User area shell (Design System: AppLayout.vue). */
const { title = undefined, breadcrumbs = [] } = defineProps<{
    title?: string;
    breadcrumbs?: BreadcrumbItem[];
}>();
</script>

<template>
    <AppLayout :title="title" :breadcrumbs="breadcrumbs">
        <slot />
    </AppLayout>
</template>
