<script setup lang="ts">
import {
    Ban,
    Check,
    Copy,
    Download,
    ExternalLink,
    Hourglass,
    Save,
    Scissors,
    SquarePen,
    Sparkles,
    TriangleAlert,
    WifiOff,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import GenerationCancelDialog from '@/components/generate/GenerationCancelDialog.vue';
import GenerationLogo from '@/components/generate/GenerationLogo.vue';
import GenerationNotice from '@/components/generate/GenerationNotice.vue';
import NavButton from '@/components/NavButton.vue';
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
import { useContentActions } from '@/composables/actions/content';
import { useFollowScroll } from '@/composables/useFollowScroll';
import type { PageGeneration } from '@/composables/useGeneration';
import { useGenerationCancel } from '@/composables/useGenerationCancel';
import { useTypingReveal } from '@/composables/useTypingReveal';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { COPY_MESSAGES, copyRichText } from '@/lib/clipboard';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import type { OutcomeNotice } from '@/lib/generationPanel';
import {
    outcomeNotice,
    panelConnection,
    panelShowsCancel,
    panelShowsCaret,
    panelView,
} from '@/lib/generationPanel';
import { GENERATION_MESSAGES, outputMessage } from '@/lib/generationState';
import { renderMarkdown, sanitizeHtml, withTypingCaret } from '@/lib/markdown';
import { RICH_TEXT_CLASSES } from '@/lib/richText';
import type { ContentDetail } from '@/types';

/**
 * The Generate page Output Box (HLD A6 U2, design p6–p11).
 *
 * - Idle: the empty state (p6).
 * - Active before the first text: the animated logo with "Waiting…" /
 *   "Generating…" (or the connection message) and Cancel (p7–p8).
 * - Text: rendered Markdown (markdown-it + DOMPurify) through the typing
 *   effect with a blinking caret, under a status bar with the connection
 *   state and Cancel (p9). Streaming itself has no label (U2 message table):
 *   a pulsing dot only. The box follows the text unless the user scrolls up.
 * - Completed (once the text has typed out, or after a refresh): the TipTap
 *   editor with Copy, Export TXT, Open in History and an explicit Save;
 *   leaving, or starting a new generation from the form, with unsaved edits
 *   asks first (p10, G-28). The form is the only place to start one.
 * - `variant="quick"` (Dashboard Quick Generate, HLD U1): the same states,
 *   Cancel and outcome bars inside the Quick Generate card; Completed shows
 *   the saved content read-only with Copy and "Open in editor" (no TipTap).
 * - Incomplete / Failed / Cancelled / Expired: the outcome bar (p11) above
 *   the read-only text, which is never saved (D-025, D-028).
 * - Cancel follows D-028 final: disabled while the connection is lost or a
 *   cancel is in flight; the dialog opens only after 409 `output_started`.
 */
/** TipTap loads only when a Completed output is shown (keeps the page light). */
const RichEditor = defineAsyncComponent(
    () => import('@/components/RichEditor.vue'),
);

const props = defineProps<{
    generation: PageGeneration;
    /** A Completed owner after a refresh, shown at once from Content History. */
    ownerContent?: ContentDetail | null;
    /** `quick`: the compact Dashboard Output Box (HLD U1). */
    variant?: 'workspace' | 'quick';
}>();

const quick = computed(() => props.variant === 'quick');

const state = computed(() => props.generation.state.value);
const { cancel } = useGenerationCancel(props.generation);
const contentActions = useContentActions();

const { shown, caughtUp } = useTypingReveal({
    text: () => state.value.text,
    key: () => state.value.generationId,
    restored: () => state.value.restored,
});

const savedContent = computed(() =>
    state.value.phase === 'idle' ? (props.ownerContent ?? null) : null,
);

const view = computed(() =>
    panelView(state.value, savedContent.value !== null),
);
const active = computed(
    () => state.value.phase === 'starting' || state.value.phase === 'active',
);
/** The final view appears once the text has typed out (HLD C6.2). */
const finalShown = computed(
    () => state.value.phase === 'ended' && caughtUp.value,
);

const connection = computed(() => panelConnection(state.value));
const message = computed(() => outputMessage(state.value));
const showCancel = computed(() => panelShowsCancel(state.value));

/** The Completed record shown in the editor: just finished, or after a refresh. */
const completed = computed<{ id: string; html: string } | null>(() => {
    if (savedContent.value) {
        return {
            id: savedContent.value.id,
            html: savedContent.value.content_html,
        };
    }

    if (
        finalShown.value &&
        state.value.serverStatus === 'completed' &&
        state.value.contentId !== null &&
        state.value.contentHtml !== null
    ) {
        return { id: state.value.contentId, html: state.value.contentHtml };
    }

    return null;
});

const notice = computed<OutcomeNotice | null>(() =>
    finalShown.value ? outcomeNotice(state.value) : null,
);
const noticeIcons: Record<OutcomeNotice['icon'], Component> = {
    cut: Scissors,
    failed: TriangleAlert,
    expired: Hourglass,
    cancelled: Ban,
};

/** The typing caret (design p9): only while text is revealed or arriving. */
const showCaret = computed(() =>
    panelShowsCaret(state.value, {
        hasText: shown.value !== '',
        caughtUp: caughtUp.value,
        notice: notice.value !== null,
    }),
);

/** Quick Generate's Completed view: the saved HTML, read-only (HLD U1). */
const readOnly = ref<HTMLElement | null>(null);
const completedHtml = computed(() =>
    completed.value ? sanitizeHtml(completed.value.html) : '',
);

/** Live / read-only text, rendered from the revealed part only. */
const renderedText = computed(() => {
    const html = renderMarkdown(shown.value);

    return showCaret.value && html !== '' ? withTypingCaret(html) : html;
});

// Auto-scroll (U2): follow the revealed text unless the user scrolled up.
const scroller = ref<HTMLElement | null>(null);
const { onScroll, reset: followAgain } = useFollowScroll(
    scroller,
    () => shown.value,
);

watch(
    () => state.value.generationId,
    () => followAgain(),
);

// Completed editing (G-28): explicit Save only; leaving with edits asks.
const editor = ref<{ getHTML(): string; getText(): string } | null>(null);
const dirty = ref(false);
const saving = ref(false);
const exporting = ref(false);
const unsaved = useUnsavedChanges(dirty);

watch(
    () => completed.value?.id,
    () => {
        dirty.value = false;
    },
);

async function save(): Promise<void> {
    if (!completed.value || !editor.value || saving.value) {
        return;
    }

    saving.value = true;
    const result = await contentActions.save(
        completed.value.id,
        editor.value.getHTML(),
    );
    saving.value = false;

    if (result.ok) {
        dirty.value = false;
        toast.success(result.message);

        return;
    }

    toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
}

async function exportTxt(): Promise<void> {
    if (!completed.value || exporting.value) {
        return;
    }

    exporting.value = true;
    const result = await contentActions.exportTxt(completed.value.id);
    exporting.value = false;

    if (!result.ok) {
        toast.error(result.message, { duration: ERROR_TOAST_DURATION_MS });
    }
}

async function copy(): Promise<void> {
    let copied: boolean;

    if (completed.value && editor.value) {
        copied = await copyRichText(
            editor.value.getHTML(),
            editor.value.getText(),
        );
    } else if (completed.value && readOnly.value) {
        copied = await copyRichText(
            completedHtml.value,
            readOnly.value.innerText.trim(),
        );
    } else {
        copied = await copyRichText(
            renderMarkdown(state.value.text),
            state.value.text,
        );
    }

    if (copied) {
        toast.success(COPY_MESSAGES.copied);
    } else {
        toast.error(COPY_MESSAGES.failed, {
            duration: ERROR_TOAST_DURATION_MS,
        });
    }
}

/**
 * Asked by the Generate form before it starts (G-28): resolves true at once
 * without unsaved edits, otherwise after "Discard changes"; "Keep editing"
 * resolves false and nothing starts.
 */
function confirmDiscard(): Promise<boolean> {
    return unsaved.confirm();
}

defineExpose({ confirmDiscard });
</script>

<template>
    <section
        aria-label="Output"
        class="flex min-w-0 flex-col overflow-hidden"
        :class="
            quick
                ? 'border-t border-border'
                : 'min-h-64 rounded-lg border border-border bg-card shadow-xs'
        "
    >
        <!-- Empty state (design p6). -->
        <div
            v-if="view === 'empty'"
            class="flex flex-1 flex-col items-center justify-center gap-2 px-6 py-12 text-center"
        >
            <span
                class="mb-1 flex size-11 items-center justify-center rounded-lg bg-accent text-accent-foreground"
                aria-hidden="true"
            >
                <Sparkles class="size-5" />
            </span>
            <h2 class="text-[15px] font-semibold">
                Your content will appear here
            </h2>
            <p class="max-w-sm text-[13px] text-muted-foreground">
                Enter a topic, pick a tone and language, then press Generate.
                You're charged only when it completes.
            </p>
        </div>

        <!-- Active, before the first text: animated logo (design p7–p8). -->
        <div
            v-else-if="view === 'logo'"
            class="flex flex-1 flex-col items-center justify-center gap-3 px-6 text-center"
            :class="quick ? 'py-8' : 'py-12'"
        >
            <GenerationLogo :animated="connection === 'connected'" />
            <p
                class="max-w-sm text-sm"
                :class="
                    connection === 'lost'
                        ? 'text-foreground'
                        : 'text-muted-foreground'
                "
                role="status"
                aria-live="polite"
            >
                {{ message }}
            </p>
            <Button
                v-if="showCancel"
                variant="ghost"
                size="sm"
                :disabled="!generation.canCancel.value"
                @click="cancel"
            >
                <Spinner v-if="generation.cancelling.value" class="size-3.5" />
                Cancel
            </Button>
        </div>

        <!-- Completed: editor with the actions (design p10, G-28). -->
        <template v-else-if="completed">
            <div
                class="flex min-w-0 flex-col gap-2.5 border-b border-border px-4 py-3 sm:px-5"
            >
                <div
                    class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1.5 text-[13px]"
                    role="status"
                >
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-success-soft px-2.5 py-0.5 text-xs font-medium text-success"
                    >
                        <Check class="size-3.5" aria-hidden="true" />
                        Completed
                    </span>
                    <span class="text-muted-foreground">
                        {{ GENERATION_MESSAGES.completed }}
                    </span>
                    <span
                        v-if="dirty"
                        class="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-0.5 text-xs font-medium"
                    >
                        <span
                            class="size-1.5 rounded-full bg-warning"
                            aria-hidden="true"
                        />
                        Unsaved changes
                    </span>
                </div>
                <div
                    v-if="quick"
                    class="flex min-w-0 flex-wrap items-center gap-1.5"
                >
                    <Button variant="ghost" size="sm" @click="copy">
                        <Copy class="size-4" />
                        Copy
                    </Button>
                    <NavButton
                        :href="`/content/${completed.id}`"
                        variant="outline"
                        size="sm"
                    >
                        <SquarePen class="size-4" />
                        Open in editor
                    </NavButton>
                </div>
                <div v-else class="flex min-w-0 flex-wrap items-center gap-1.5">
                    <Button variant="ghost" size="sm" @click="copy">
                        <Copy class="size-4" />
                        Copy
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        :disabled="exporting"
                        @click="exportTxt"
                    >
                        <Spinner v-if="exporting" class="size-4" />
                        <Download v-else class="size-4" />
                        Export TXT
                    </Button>
                    <NavButton
                        :href="`/content/${completed.id}`"
                        variant="ghost"
                        size="sm"
                    >
                        <ExternalLink class="size-4" />
                        Open in History
                    </NavButton>
                    <Button
                        size="sm"
                        :disabled="!dirty || saving"
                        @click="save"
                    >
                        <Spinner v-if="saving" class="size-4" />
                        <Save v-else class="size-4" />
                        Save
                    </Button>
                </div>
            </div>
            <div
                v-if="quick"
                class="max-h-[min(70vh,40rem)] min-w-0 overflow-y-auto px-4 py-4 sm:px-5"
            >
                <!-- eslint-disable-next-line vue/no-v-html -- saved content HTML, sanitised on save (C7.4) and again by DOMPurify (lib/markdown.ts) -->
                <div
                    ref="readOnly"
                    :class="RICH_TEXT_CLASSES"
                    v-html="completedHtml"
                />
            </div>
            <RichEditor
                v-else
                ref="editor"
                :key="completed.id"
                :content="completed.html"
                label="Generated content"
                @change="dirty = true"
            />
        </template>

        <!-- Text: streaming, typing out, or kept after another outcome. -->
        <template v-else>
            <!-- Outcome bar (design p11). -->
            <GenerationNotice
                v-if="notice && message"
                :tone="notice.tone"
                :icon="noticeIcons[notice.icon]"
                :title="notice.title"
                :message="message"
                :alert="notice.alert"
            >
                <template #actions>
                    <Button
                        v-if="notice.copy"
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        @click="copy"
                    >
                        <Copy class="size-4" />
                        Copy
                    </Button>
                </template>
            </GenerationNotice>

            <!-- Status bar while active or typing out (design p9). -->
            <div
                v-else
                class="flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-border px-4 py-2.5 sm:px-5"
            >
                <div
                    class="flex min-w-0 items-center gap-2 text-[13px]"
                    role="status"
                    aria-live="polite"
                >
                    <span
                        v-if="connection === 'reconnecting'"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-0.5 text-xs font-medium"
                    >
                        <Spinner class="size-3" />
                        {{ message }}
                    </span>
                    <template v-else-if="connection === 'lost'">
                        <WifiOff
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <span class="min-w-0">{{ message }}</span>
                    </template>
                    <template v-else>
                        <!-- Streaming has no label (U2): a quiet live dot only. -->
                        <span
                            class="size-2 shrink-0 rounded-full bg-primary motion-safe:animate-pulse"
                            aria-hidden="true"
                        />
                        <span class="sr-only">Generating</span>
                    </template>
                </div>
                <Button
                    v-if="showCancel"
                    variant="outline"
                    size="sm"
                    class="shrink-0"
                    :disabled="!generation.canCancel.value"
                    @click="cancel"
                >
                    <Spinner
                        v-if="generation.cancelling.value"
                        class="size-3.5"
                    />
                    Cancel
                </Button>
            </div>

            <div
                v-if="renderedText !== ''"
                ref="scroller"
                class="max-h-[min(70vh,40rem)] min-w-0 overflow-y-auto px-4 py-4 sm:px-5"
                @scroll.passive="onScroll"
            >
                <!-- eslint-disable-next-line vue/no-v-html -- Markdown rendered without raw HTML and sanitised by DOMPurify (lib/markdown.ts) -->
                <div
                    :class="[
                        RICH_TEXT_CLASSES,
                        notice ? 'text-muted-foreground' : '',
                    ]"
                    :aria-busy="!caughtUp || active ? 'true' : undefined"
                    v-html="renderedText"
                />
            </div>
        </template>

        <GenerationCancelDialog :generation="generation" />

        <!-- G-28: leaving or starting a new generation with unsaved edits asks first. -->
        <Dialog
            :open="unsaved.confirmOpen.value"
            @update:open="(open) => !open && unsaved.stay()"
        >
            <DialogContent class="sm:max-w-md" :show-close-button="false">
                <DialogHeader class="text-left">
                    <template v-if="unsaved.reason.value === 'generate'">
                        <DialogTitle>Discard unsaved changes?</DialogTitle>
                        <DialogDescription>
                            Your edits to this content haven't been saved.
                            Starting a new generation will discard them.
                        </DialogDescription>
                    </template>
                    <template v-else>
                        <DialogTitle>Leave without saving?</DialogTitle>
                        <DialogDescription>
                            Your edits to this content haven't been saved. If
                            you leave, they'll be discarded.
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
    </section>
</template>

<style scoped>
/* Typing caret at the end of the streamed text (design p9). */
:deep(.typing-caret) {
    display: inline-block;
    width: 2px;
    height: 1.1em;
    margin-left: 2px;
    vertical-align: -0.2em;
    border-radius: 1px;
    background-color: var(--color-primary);
}

@media (prefers-reduced-motion: no-preference) {
    :deep(.typing-caret) {
        animation: caret-blink 1s step-end infinite;
    }
}

@keyframes caret-blink {
    50% {
        opacity: 0;
    }
}
</style>
