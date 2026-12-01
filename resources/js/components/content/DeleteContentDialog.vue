<script setup lang="ts">
import { Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { CONTENT_MESSAGES } from '@/lib/contentHistory';

/**
 * Delete content (HLD U3b, B4.3, design p19): names the prompt; Cancel does
 * nothing; Delete removes the item permanently (no refund, the ledger row
 * then shows "Content deleted").
 */
defineProps<{
    /** The prompt/title of the item to delete, or null when closed. */
    title: string | null;
    deleting: boolean;
}>();

const emit = defineEmits<{
    close: [];
    confirm: [];
}>();
</script>

<template>
    <Dialog
        :open="title !== null"
        @update:open="(open: boolean) => !open && !deleting && emit('close')"
    >
        <DialogContent class="sm:max-w-md" :show-close-button="false">
            <DialogHeader class="flex-row items-start gap-3 text-left">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-md bg-danger-soft text-danger"
                    aria-hidden="true"
                >
                    <Trash2 class="size-4" />
                </span>
                <div class="flex min-w-0 flex-col gap-1.5">
                    <DialogTitle>{{
                        CONTENT_MESSAGES.deleteTitle
                    }}</DialogTitle>
                    <DialogDescription class="break-words">
                        {{ CONTENT_MESSAGES.deleteBody(title ?? '') }}
                    </DialogDescription>
                </div>
            </DialogHeader>
            <DialogFooter>
                <Button
                    variant="outline"
                    :disabled="deleting"
                    @click="emit('close')"
                >
                    Cancel
                </Button>
                <Button
                    variant="destructive"
                    :disabled="deleting"
                    @click="emit('confirm')"
                >
                    <Spinner v-if="deleting" class="size-4" />
                    Delete
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
