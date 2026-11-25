<script setup lang="ts">
import { Toaster } from '@/components/ui/sonner';

/** Public pages frame. Navbar and footer components are added in Phase 4 (HLD A4). */
</script>

<template>
    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <main class="flex-1">
            <slot />
        </main>
        <Toaster />
    </div>
</template>
