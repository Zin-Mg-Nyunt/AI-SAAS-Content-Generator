<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { useUnsavedChanges } from '@/composables/useUnsavedChanges';

/**
 * "Leave without saving?" / "Discard unsaved changes?" (HLD G-28, B4.2) for
 * a `useUnsavedChanges` guard: the Generate page editor and Content Detail.
 */
withDefaults(
    defineProps<{
        unsaved: ReturnType<typeof useUnsavedChanges>;
        /** What is lost, in the "Leave without saving?" text. */
        subject?: string;
    }>(),
    { subject: 'Your edits to this content' },
);
</script>

<template>
    <Dialog
        :open="unsaved.confirmOpen.value"
        @update:open="(open: boolean) => !open && unsaved.stay()"
    >
        <DialogContent class="sm:max-w-md" :show-close-button="false">
            <DialogHeader class="text-left">
                <template v-if="unsaved.reason.value === 'generate'">
                    <DialogTitle>Discard unsaved changes?</DialogTitle>
                    <DialogDescription>
                        Your edits to this content haven't been saved. Starting
                        a new generation will discard them.
                    </DialogDescription>
                </template>
                <template v-else-if="unsaved.reason.value === 'edit'">
                    <DialogTitle>Discard unsaved changes?</DialogTitle>
                    <DialogDescription>
                        Your changes in this panel haven't been saved. If you
                        continue, they'll be discarded.
                    </DialogDescription>
                </template>
                <template v-else>
                    <DialogTitle>Leave without saving?</DialogTitle>
                    <DialogDescription>
                        {{ subject }} haven't been saved. If you leave, they'll
                        be discarded.
                    </DialogDescription>
                </template>
            </DialogHeader>
            <DialogFooter>
                <Button variant="outline" @click="unsaved.stay()">
                    Keep editing
                </Button>
                <Button variant="destructive" @click="unsaved.leave()">
                    Discard changes
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
