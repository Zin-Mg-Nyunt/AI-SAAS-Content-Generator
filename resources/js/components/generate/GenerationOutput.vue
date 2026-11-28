<script setup lang="ts">
import { computed } from 'vue';
import { toast } from 'vue-sonner';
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
import { useTypingReveal } from '@/composables/useTypingReveal';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { CANCEL_DIALOG, outputMessage } from '@/lib/generationState';
import type { ContentDetail } from '@/types';

/**
 * TEMPORARY minimal output for the A5.3 engine, shared by the Generate page
 * and Quick Generate. A5.4 replaces it with the real output panel (animated
 * logo, formatted Markdown, auto-scroll, TipTap editor, Copy / Export /
 * Save). It already carries the A5.3 behaviour: the status lines of the HLD
 * A6 U2 message table, the typing effect (C6.2), Cancel in queued /
 * processing / streaming (disabled while the connection is lost or a cancel
 * is in flight) and the D-028 final confirmation dialog after a 409
 * `output_started`. The `empty` slot shows while idle.
 */
const props = defineProps<{
    generation: PageGeneration;
    /** A Completed owner after a refresh: shown at once, no typing (HLD U2). */
    ownerContent?: ContentDetail | null;
}>();

const state = computed(() => props.generation.state.value);

const { shown, caughtUp } = useTypingReveal({
    text: () => state.value.text,
    key: () => state.value.generationId,
    restored: () => state.value.restored,
});

const active = computed(
    () => state.value.phase === 'starting' || state.value.phase === 'active',
);
const ended = computed(() => state.value.phase === 'ended');
/** The final view appears once the cursor reached the end (HLD C6.2). */
const finalShown = computed(() => ended.value && caughtUp.value);

const message = computed(() => outputMessage(state.value));
const statusLine = computed(() => (active.value ? message.value : null));
const lost = computed(
    () => state.value.phase === 'active' && state.value.connection === 'lost',
);
const spinning = computed(() => active.value && !lost.value);
const showCancel = computed(() => state.value.phase === 'active');

const savedContent = computed(() =>
    state.value.phase === 'idle' ? (props.ownerContent ?? null) : null,
);

async function cancel(): Promise<void> {
    const result = await props.generation.cancel();

    if (!result.ok && !result.confirm) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

async function confirmCancel(): Promise<void> {
    const result = await props.generation.confirmCancel();

    if (!result.ok && !result.confirm) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

function onDialogOpen(open: boolean): void {
    if (!open) {
        props.generation.keepGenerating();
    }
}
</script>

<template>
    <div
        v-if="savedContent"
        class="flex w-full min-w-0 flex-col gap-3 text-left"
    >
        <!-- Saved content (sanitised by the server, HLD C7.4). -->
        <div
            class="text-sm leading-relaxed [&_h1]:text-lg [&_h1]:font-semibold [&_h2]:mt-3 [&_h2]:font-semibold [&_li]:ml-5 [&_li]:list-disc [&_p]:mt-2"
            v-html="savedContent.content_html"
        />
        <p class="text-[13px] text-muted-foreground" role="status">
            Saved to your Content History.
        </p>
    </div>

    <slot v-else-if="state.phase === 'idle'" name="empty" />

    <div v-else class="flex w-full min-w-0 flex-col gap-3 text-left">
        <div
            v-if="statusLine || showCancel"
            class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground"
            aria-live="polite"
        >
            <Spinner v-if="spinning" class="size-4 shrink-0" />
            <span v-if="statusLine" class="min-w-0">{{ statusLine }}</span>
            <Button
                v-if="showCancel"
                variant="link"
                size="sm"
                class="px-0"
                :disabled="!generation.canCancel.value"
                @click="cancel"
            >
                <Spinner v-if="generation.cancelling.value" class="size-3.5" />
                Cancel
            </Button>
        </div>

        <pre
            v-if="shown !== ''"
            class="font-sans text-sm leading-relaxed whitespace-pre-wrap"
            :aria-busy="!caughtUp || active ? 'true' : undefined"
            >{{ shown }}</pre>

        <template v-if="finalShown">
            <p
                v-if="state.serverStatus === 'incomplete'"
                class="rounded-md border border-warning/40 bg-warning-soft px-3 py-2 text-[13px]"
                role="status"
            >
                {{ message }}
            </p>
            <p
                v-else-if="state.serverStatus === 'failed'"
                class="text-sm text-danger"
                role="alert"
            >
                {{ message }}
            </p>
            <p
                v-else-if="state.serverStatus === 'expired'"
                class="rounded-md border border-warning/40 bg-warning-soft px-3 py-2 text-[13px]"
                role="alert"
            >
                {{ message }}
            </p>
            <p v-else class="text-[13px] text-muted-foreground" role="status">
                {{ message }}
            </p>

            <div>
                <Button variant="outline" size="sm" @click="generation.reset()">
                    New generation
                </Button>
            </div>
        </template>
    </div>

    <!-- D-028 final: shown only after the server answered 409 output_started. -->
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
