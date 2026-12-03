<script setup lang="ts">
import { Trash2, X } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { Button } from '@/components/ui/button';

/**
 * The admin catalog edit style (Credit Packages, design part 2 p3; D-035): a
 * panel beside the list with the fields and a Delete / Cancel / Save footer.
 * Give it a `key` per record so each one starts with fresh fields.
 */
defineProps<{
    id: string;
    title: string;
    saveLabel: string;
    saving: boolean;
    /** Delete is offered for an existing record only. */
    canDelete: boolean;
}>();

const emit = defineEmits<{ close: []; submit: []; remove: [] }>();

const panel = ref<HTMLElement | null>(null);

onMounted(() => {
    // Below the list on smaller screens: bring the form into view.
    panel.value?.scrollIntoView({ block: 'nearest' });
    panel.value
        ?.querySelector<HTMLElement>('form input')
        ?.focus({ preventScroll: true });
});
</script>

<template>
    <aside
        ref="panel"
        class="min-w-0 rounded-lg border border-border bg-card shadow-xs xl:sticky xl:top-4 xl:max-h-[calc(100dvh-2rem)] xl:overflow-y-auto"
        :aria-labelledby="`${id}-title`"
        @keydown.esc="emit('close')"
    >
        <div
            class="flex items-center justify-between gap-2 border-b border-border p-4"
        >
            <h2 :id="`${id}-title`" class="text-[15px] font-semibold">
                {{ title }}
            </h2>
            <Button
                variant="ghost"
                size="icon"
                class="size-8 shrink-0"
                aria-label="Close"
                @click="emit('close')"
            >
                <X class="size-4" />
            </Button>
        </div>
        <form
            class="flex flex-col gap-4 p-4"
            novalidate
            @submit.prevent="emit('submit')"
        >
            <slot />
            <div
                class="sticky bottom-0 -mx-4 -mb-4 flex flex-wrap justify-end gap-2 border-t border-border bg-card p-4"
            >
                <Button
                    v-if="canDelete"
                    type="button"
                    variant="ghost"
                    class="mr-auto text-danger"
                    @click="emit('remove')"
                >
                    <Trash2 class="size-4" />Delete
                </Button>
                <Button type="button" variant="outline" @click="emit('close')">
                    Cancel
                </Button>
                <Button type="submit" :disabled="saving">{{
                    saveLabel
                }}</Button>
            </div>
        </form>
    </aside>
</template>
