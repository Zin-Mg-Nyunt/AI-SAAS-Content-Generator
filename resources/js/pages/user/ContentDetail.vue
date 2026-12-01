<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronRight, Copy, Download, Save, Trash2 } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import DeleteContentDialog from '@/components/content/DeleteContentDialog.vue';
import RichEditor from '@/components/RichEditor.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import UnsavedChangesDialog from '@/components/UnsavedChangesDialog.vue';
import { useContentActions } from '@/composables/actions/content';
import { useUnsavedChanges } from '@/composables/useUnsavedChanges';
import { COPY_MESSAGES, copyRichText } from '@/lib/clipboard';
import {
    CONTENT_MESSAGES,
    CONTENT_SAVED_DESCRIPTION,
    detailDate,
} from '@/lib/contentHistory';
import { LANGUAGE_LABELS } from '@/lib/dashboard';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { useNavTarget } from '@/lib/navigation';
import { templateIcon } from '@/lib/templateIcons';
import type { ContentDetailPageProps } from '@/types';

/**
 * Content Detail / Editor (HLD A6 U3a, B4.2, B4.3, design p20–p21): the
 * prompt as the title, the TipTap editor, Save (in place, no versions, no
 * credits), Copy (rich + plain), Export TXT, Delete, and the Details card
 * with the template and tone snapshots. Leaving with unsaved edits asks
 * first (G-28).
 */
defineOptions({
    layout: { title: 'Content' },
});

const props = defineProps<ContentDetailPageProps>();

const contentActions = useContentActions();
const navTarget = useNavTarget();
const history = computed(() => navTarget('/content'));

/** Dates in the visitor's time zone after mount (UTC on the first render). */
const local = ref(false);

onMounted(() => {
    local.value = true;
});

const editor = ref<InstanceType<typeof RichEditor> | null>(null);
const dirty = ref(false);
const saving = ref(false);
const exporting = ref(false);
/** "Last edited" after a save on this page (Stage D: from the server's reply). */
const updatedAt = ref(props.content.updated_at);
const unsaved = useUnsavedChanges(dirty);

const icon = computed(() => templateIcon(props.content.template.icon));
const lang = computed(() =>
    props.content.language === 'my' ? 'my' : undefined,
);
const edited = computed(() => updatedAt.value !== props.content.created_at);

function showError(message: string): void {
    toast.error(message, { duration: ERROR_TOAST_DURATION_MS });
}

async function save(): Promise<void> {
    if (!editor.value || saving.value || !dirty.value) {
        return;
    }

    saving.value = true;
    const result = await contentActions.save(
        props.content.id,
        editor.value.getHTML(),
    );
    saving.value = false;

    if (!result.ok) {
        showError(result.message);

        return;
    }

    dirty.value = false;
    updatedAt.value = new Date().toISOString();
    toast.success(result.message, { description: CONTENT_SAVED_DESCRIPTION });
}

async function copy(): Promise<void> {
    const copied = editor.value
        ? await copyRichText(editor.value.getHTML(), editor.value.getText())
        : false;

    if (copied) {
        toast.success(COPY_MESSAGES.copied);
    } else {
        showError(COPY_MESSAGES.failed);
    }
}

async function exportTxt(): Promise<void> {
    if (exporting.value) {
        return;
    }

    exporting.value = true;
    const result = await contentActions.exportTxt(props.content.id);
    exporting.value = false;

    if (!result.ok) {
        showError(result.message);
    }
}

const confirmingDelete = ref(false);
const deleting = ref(false);

async function confirmDelete(): Promise<void> {
    if (deleting.value) {
        return;
    }

    deleting.value = true;
    const result = await contentActions.remove(props.content.id);
    deleting.value = false;

    if (!result.ok) {
        showError(result.message);

        return;
    }

    confirmingDelete.value = false;
    // The item is gone: its unsaved edits no longer matter.
    dirty.value = false;
    toast.success(CONTENT_MESSAGES.deleted);

    if (history.value.available) {
        router.visit(history.value.href);
    }
}
</script>

<template>
    <Head :title="content.title" />

    <nav aria-label="Breadcrumb" class="-mb-2 text-[13px]">
        <ol class="flex min-w-0 items-center gap-1.5 text-muted-foreground">
            <li class="shrink-0">
                <Link
                    v-if="history.available"
                    :href="history.href"
                    class="rounded-sm hover:text-foreground hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    Content History
                </Link>
                <span v-else>Content History</span>
            </li>
            <li aria-hidden="true" class="shrink-0">
                <ChevronRight class="size-3.5" />
            </li>
            <li class="min-w-0 truncate text-foreground" aria-current="page">
                <span :lang="lang">{{ content.title }}</span>
            </li>
        </ol>
    </nav>

    <div
        class="flex min-w-0 flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
    >
        <div class="min-w-0 space-y-1">
            <h1
                class="text-2xl font-semibold tracking-tight break-words sm:text-[30px] sm:leading-[38px]"
                :lang="lang"
            >
                {{ content.title }}
            </h1>
            <p class="text-sm text-muted-foreground">
                Your original prompt is used as the title.
            </p>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <span
                v-if="dirty"
                class="inline-flex items-center gap-1.5 rounded-full bg-warning-soft px-2.5 py-0.5 text-xs font-medium"
                role="status"
            >
                <span
                    class="size-1.5 rounded-full bg-warning"
                    aria-hidden="true"
                />
                Unsaved changes
            </span>
            <Button variant="outline" size="sm" @click="copy">
                <Copy class="size-4" />
                Copy
            </Button>
            <Button
                variant="outline"
                size="sm"
                :disabled="exporting"
                @click="exportTxt"
            >
                <Spinner v-if="exporting" class="size-4" />
                <Download v-else class="size-4" />
                Export TXT
            </Button>
            <Button
                variant="outline"
                size="icon"
                class="size-8"
                aria-label="Delete content"
                title="Delete"
                @click="confirmingDelete = true"
            >
                <Trash2 class="size-4" />
            </Button>
            <Button size="sm" :disabled="!dirty || saving" @click="save">
                <Spinner v-if="saving" class="size-4" />
                <Save v-else class="size-4" />
                Save
            </Button>
        </div>
    </div>

    <div
        class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_16rem]"
    >
        <section
            aria-label="Editor"
            class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
        >
            <RichEditor
                ref="editor"
                :key="content.id"
                :content="content.content_html"
                label="Content"
                @change="dirty = true"
            />
        </section>

        <aside
            aria-labelledby="content-details-title"
            class="min-w-0 rounded-lg border border-border bg-card p-4 shadow-xs"
        >
            <h2 id="content-details-title" class="text-sm font-semibold">
                Details
            </h2>
            <dl class="mt-3 flex flex-col gap-3 text-[13px]">
                <div>
                    <dt class="text-xs text-muted-foreground">Template</dt>
                    <dd class="mt-1 flex items-center gap-2">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground"
                            aria-hidden="true"
                        >
                            <component :is="icon" class="size-3.5" />
                        </span>
                        <span class="min-w-0 break-words">{{
                            content.template.name
                        }}</span>
                    </dd>
                    <dd v-if="!content.template.available" class="mt-1">
                        <Badge variant="secondary" class="text-[11px]">
                            no longer available
                        </Badge>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Tone</dt>
                    <dd class="mt-1 break-words">{{ content.tone.name }}</dd>
                    <dd v-if="!content.tone.available" class="mt-1">
                        <Badge variant="secondary" class="text-[11px]">
                            no longer available
                        </Badge>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Language</dt>
                    <dd class="mt-1">
                        {{ LANGUAGE_LABELS[content.language] }}
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Created</dt>
                    <dd class="mt-1 tabular-nums">
                        <time :datetime="content.created_at">{{
                            detailDate(content.created_at, local)
                        }}</time>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-muted-foreground">Last edited</dt>
                    <dd class="mt-1 tabular-nums">
                        <time v-if="edited" :datetime="updatedAt">{{
                            detailDate(updatedAt, local)
                        }}</time>
                        <span v-else class="text-muted-foreground"
                            >Not edited</span
                        >
                    </dd>
                </div>
            </dl>
            <p
                class="mt-4 border-t border-border pt-3 text-xs leading-5 text-muted-foreground"
            >
                Edits, copies and exports never use credits. Saving updates this
                item in place; there are no versions. Only you can see this
                content.
            </p>
        </aside>
    </div>

    <DeleteContentDialog
        :title="confirmingDelete ? content.title : null"
        :deleting="deleting"
        @close="confirmingDelete = false"
        @confirm="confirmDelete"
    />

    <UnsavedChangesDialog :unsaved="unsaved" />
</template>
