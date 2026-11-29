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
import { Spinner } from '@/components/ui/spinner';
import type { PageGeneration } from '@/composables/useGeneration';
import { useGenerationCancel } from '@/composables/useGenerationCancel';
import { CANCEL_DIALOG } from '@/lib/generationState';

/**
 * The cancel confirmation (HLD A6 U2 message table, D-028 final K: exact
 * owner-approved copy). Shown only after the server answered 409
 * `output_started`; confirming resends the cancel with `accept_charge`.
 * The confirm button is disabled while the connection is lost or a cancel
 * request is in flight.
 */
const props = defineProps<{
    generation: PageGeneration;
}>();

const { confirmCancel, onDialogOpen } = useGenerationCancel(props.generation);
</script>

<template>
    <Dialog :open="generation.confirmOpen.value" @update:open="onDialogOpen">
        <DialogContent class="sm:max-w-md" :show-close-button="false">
            <DialogHeader class="text-left">
                <DialogTitle>{{ CANCEL_DIALOG.title }}</DialogTitle>
                <DialogDescription>{{ CANCEL_DIALOG.body }}</DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button
                    variant="outline"
                    :disabled="generation.cancelling.value"
                    @click="generation.keepGenerating()"
                >
                    {{ CANCEL_DIALOG.keep }}
                </Button>
                <Button
                    variant="destructive"
                    :disabled="!generation.canConfirmCancel.value"
                    @click="confirmCancel"
                >
                    <Spinner
                        v-if="generation.cancelling.value"
                        class="size-4"
                    />
                    {{ CANCEL_DIALOG.confirm }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
