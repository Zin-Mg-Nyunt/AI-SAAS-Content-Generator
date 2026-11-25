<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

const page = usePage();

/** Available credits (balance minus reserved); shared from Phase 3. */
const credits = computed(() => page.props.credits);
</script>

<template>
    <div
        v-if="credits"
        class="rounded-lg border border-sidebar-border bg-muted p-3 group-data-[collapsible=icon]:hidden"
    >
        <div class="mb-2 flex items-center justify-between text-xs">
            <span class="text-muted-foreground">Available credits</span>
            <span class="font-semibold text-link tabular-nums">{{
                credits.available.toLocaleString()
            }}</span>
        </div>
        <!-- Becomes a link to /billing in Phase 9. -->
        <Button variant="outline" size="sm" class="w-full" disabled>
            <Plus class="size-4" />
            Buy credits
        </Button>
    </div>
</template>
