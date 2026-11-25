<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import UiPreviewContent from '@/components/dev/UiPreviewContent.vue';

defineOptions({
    layout: { title: 'UI preview (admin shell)' },
});
</script>

<template>
    <Head title="UI preview (admin shell)" />
    <UiPreviewContent shell="admin" />
</template>
