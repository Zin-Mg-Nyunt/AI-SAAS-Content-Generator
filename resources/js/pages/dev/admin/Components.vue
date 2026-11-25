<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import ComponentShowcase from '@/dev/components/ComponentShowcase.vue';

defineOptions({
    layout: { title: 'Components (preview, admin shell)' },
});
</script>

<template>
    <Head title="Components (preview, admin shell)" />
    <div data-preview-only="__PREVIEW_ONLY__">
        <ComponentShowcase shell="admin" />
    </div>
</template>
