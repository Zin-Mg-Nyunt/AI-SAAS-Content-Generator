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

/** Delete confirmation for admin records (design p21). */
defineProps<{
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    deleting: boolean;
}>();

const emit = defineEmits<{ close: []; confirm: [] }>();
</script>

<template>
    <Dialog
        :open="open"
        @update:open="(value: boolean) => !value && !deleting && emit('close')"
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
                    <DialogTitle class="break-words">{{ title }}</DialogTitle>
                    <DialogDescription>{{ description }}</DialogDescription>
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
                    {{ confirmLabel }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
