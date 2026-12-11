<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { FileText, SearchX, WandSparkles } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import ContentFilters from '@/components/content/ContentFilters.vue';
import ContentRow from '@/components/content/ContentRow.vue';
import DeleteContentDialog from '@/components/content/DeleteContentDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import ListPagination from '@/components/ListPagination.vue';
import NavButton from '@/components/NavButton.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import {
    useContentActions,
    useContentCopyLoader,
} from '@/composables/actions/content';
import { COPY_MESSAGES, copyRichTextFrom } from '@/lib/clipboard';
import {
    CONTENT_MESSAGES,
    EMPTY_FILTERS,
    hasActiveFilters,
    historyQuery,
    noResultsMessage,
} from '@/lib/contentHistory';
import { ERROR_TOAST_DURATION_MS } from '@/lib/flashToast';
import { useNavTarget } from '@/lib/navigation';
import type {
    ContentCopy,
    ContentHistoryFilters,
    ContentHistoryPageProps,
    ContentListItem,
} from '@/types';

/**
 * Content History (HLD A6 U3, B4.1, design p16–p19): search and filters
 * (server-side, combinable, newest first, 20 per page), rows with Open,
 * Copy, Export TXT and Delete, and the "No content yet" / "No results"
 * states. Filter changes reload only the list props and keep the query
 * string in the URL.
 */
defineOptions({
    layout: { title: 'Content History' },
});

const props = defineProps<ContentHistoryPageProps>();

const contentActions = useContentActions();
const navTarget = useNavTarget();

/** Set after mount: dates and presets depend on the visitor's clock. */
const now = ref<Date | null>(null);

onMounted(() => {
    now.value = new Date();
});

// --- Search and filters -----------------------------------------------------

const search = ref(props.filters.q ?? '');
let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters.q,
    (q) => {
        if ((q ?? '') !== search.value.trim()) {
            search.value = q ?? '';
        }
    },
);

function visit(filters: ContentHistoryFilters): void {
    router.get(navTarget('/content').href, historyQuery(filters), {
        only: ['contents', 'filters', 'hasContent'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function change(patch: Partial<ContentHistoryFilters>): void {
    visit({ ...props.filters, q: search.value.trim() || null, ...patch });
}

watch(search, (value) => {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }

    searchTimer = setTimeout(() => {
        if ((props.filters.q ?? '') !== value.trim()) {
            change({ q: value.trim() || null });
        }
    }, 300);
});

onBeforeUnmount(() => {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }
});

function clearFilters(): void {
    search.value = '';
    visit(EMPTY_FILTERS);
}

const filtersActive = computed(() => hasActiveFilters(props.filters));

// --- Rows -------------------------------------------------------------------

/** Deleted on this page (Stage D: the reload no longer contains them). */
const deletedIds = ref(new Set<string>());
const rows = computed(() =>
    props.contents.data.filter((item) => !deletedIds.value.has(item.id)),
);

function showError(message: string): void {
    toast.error(message, { duration: ERROR_TOAST_DURATION_MS });
}

// --- Copy (D-050): the full text is fetched only when asked for -------------

const loadForCopy = useContentCopyLoader();
/** Loaded texts of this page view, by id and last change; failures are retried. */
const copyCache = new Map<string, Promise<ContentCopy>>();
const copyingId = ref<string | null>(null);

function fullText(
    item: ContentListItem,
): Promise<{ html: string; plain: string }> {
    const key = `${item.id}@${item.updated_at}`;
    let loaded = copyCache.get(key);

    if (!loaded) {
        loaded = loadForCopy(item.id);
        copyCache.set(key, loaded);
        loaded.catch(() => copyCache.delete(key));
    }

    return loaded.then((content) => ({
        html: content.content_html,
        plain: content.content_text,
    }));
}

/** Must start the clipboard write in the click itself (Safari): no await before it. */
async function copy(item: ContentListItem): Promise<void> {
    if (copyingId.value !== null) {
        return;
    }

    copyingId.value = item.id;

    try {
        if (await copyRichTextFrom(fullText(item))) {
            toast.success(COPY_MESSAGES.copied);
        } else {
            showError(COPY_MESSAGES.failed);
        }
    } finally {
        copyingId.value = null;
    }
}

async function exportTxt(item: ContentListItem): Promise<void> {
    const result = await contentActions.exportTxt(item.id);

    if (!result.ok) {
        showError(result.message);
    }
}

const deleting = ref<ContentListItem | null>(null);
const isDeleting = ref(false);

async function confirmDelete(): Promise<void> {
    const item = deleting.value;

    if (!item || isDeleting.value) {
        return;
    }

    isDeleting.value = true;
    const result = await contentActions.remove(item.id);
    isDeleting.value = false;

    if (!result.ok) {
        showError(result.message);

        return;
    }

    deleting.value = null;
    deletedIds.value = new Set([...deletedIds.value, item.id]);
    toast.success(CONTENT_MESSAGES.deleted);
}
</script>

<template>
    <Head title="Content History" />

    <PageHeader
        title="Content History"
        description="Every completed generation, private to you. Search, edit, copy or export."
    >
        <template #actions>
            <NavButton href="/generate">
                <WandSparkles class="size-4" />
                Generate content
            </NavButton>
        </template>
    </PageHeader>

    <section
        aria-label="Your content"
        class="min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs"
    >
        <ContentFilters
            v-model:search="search"
            :filters="filters"
            :options="options"
            :now="now"
            :active="filtersActive"
            @change="change"
            @clear="clearFilters"
        />

        <EmptyState
            v-if="!hasContent"
            :icon="FileText"
            title="No content yet"
            description="Completed generations are saved here automatically."
        >
            <NavButton href="/generate" size="sm">
                <WandSparkles class="size-4" />
                Generate content
            </NavButton>
        </EmptyState>

        <EmptyState
            v-else-if="rows.length === 0"
            :icon="SearchX"
            title="No results"
            :description="noResultsMessage(filters, options, now)"
        >
            <Button
                v-if="filtersActive"
                variant="outline"
                size="sm"
                @click="clearFilters"
            >
                Clear filters
            </Button>
        </EmptyState>

        <template v-else>
            <ul class="divide-y divide-border" aria-label="Content">
                <ContentRow
                    v-for="item in rows"
                    :key="item.id"
                    :item="item"
                    :now="now"
                    :copying="copyingId === item.id"
                    @copy="copy(item)"
                    @export="exportTxt(item)"
                    @delete="deleting = item"
                />
            </ul>
            <div class="border-t border-border">
                <ListPagination :page="contents" />
            </div>
        </template>
    </section>

    <DeleteContentDialog
        :title="deleting?.title ?? null"
        :deleting="isDeleting"
        @close="deleting = null"
        @confirm="confirmDelete"
    />
</template>
