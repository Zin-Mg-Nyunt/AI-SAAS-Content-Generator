<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { ChevronsUpDown, LayoutGrid, Sparkles } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import GenerationOutput from '@/components/generate/GenerationOutput.vue';
import TemplateBrowser from '@/components/generate/TemplateBrowser.vue';
import WorkspaceForm from '@/components/generate/WorkspaceForm.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useGeneration } from '@/composables/useGeneration';
import { templateIcon } from '@/lib/templateIcons';
import type { GeneratePageProps, TemplateSummary } from '@/types';

/**
 * Generate Content (HLD A6 U2). Desktop: template browser pane + workspace.
 * Below lg: a "Choose template" field opens the browser in a sheet.
 * A5.2: workspace form. A5.3: the shared generation engine resumes the
 * Output Box owner (`outputOwner`, HLD C6.3) and feeds a temporary minimal
 * output; A5.4 builds the real output panel.
 */
defineOptions({
    layout: { title: 'Generate Content' },
});

const props = defineProps<GeneratePageProps>();

const page = usePage();

/**
 * One engine per page visit. On unmount the stream stops and the app-level
 * tracker follows a still-running generation in the background (HLD C6.3);
 * Incomplete, Failed and Cancelled text is never restored (D-025, D-028).
 */
const generation = useGeneration({ owner: () => props.outputOwner });

/** A Completed owner after a refresh is shown from Content History at once. */
const ownerContent = computed(() =>
    props.outputOwner?.status === 'completed' ? props.ownerContent : null,
);

const selectedId = ref<number | null>(props.selectedTemplateId);
const sheetOpen = ref(false);
const paneBrowser = ref<InstanceType<typeof TemplateBrowser> | null>(null);

/** Available credits shared with every user page (balance minus reserved). */
const available = computed(() => page.props.credits?.available ?? 0);

const selected = computed(
    () =>
        props.options.templates.find(
            (template) => template.id === selectedId.value,
        ) ?? null,
);

function select(template: TemplateSummary): void {
    selectedId.value = template.id;
    sheetOpen.value = false;
}

/** "Change template": the sheet below lg, the search box on desktop. */
function openBrowser(): void {
    if (window.matchMedia('(min-width: 64rem)').matches) {
        paneBrowser.value?.focusSearch();

        return;
    }

    sheetOpen.value = true;
}

/** Quick action "Browse Templates" links here with ?browse=templates (HLD U1). */
onMounted(() => {
    if (
        new URL(page.url, window.location.origin).searchParams.get('browse') ===
        'templates'
    ) {
        openBrowser();
    }
});
</script>

<template>
    <Head title="Generate Content" />

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[20rem_minmax(0,1fr)]">
        <!-- Desktop template pane: sticks below the top bar and scrolls on its own. -->
        <aside
            aria-label="Templates"
            class="hidden min-w-0 overflow-hidden rounded-lg border border-border bg-card shadow-xs lg:sticky lg:top-20 lg:flex lg:max-h-[calc(100svh-7rem)] lg:flex-col"
        >
            <TemplateBrowser
                ref="paneBrowser"
                id-prefix="pane"
                :templates="options.templates"
                :categories="categories"
                :selected-id="selectedId"
                @select="select"
            />
        </aside>

        <div class="flex min-w-0 flex-col gap-6">
            <!-- Workspace card: selected template (design p6) + inputs. -->
            <div
                class="min-w-0 rounded-lg border border-border bg-card shadow-xs"
            >
                <section
                    aria-label="Selected template"
                    class="flex min-w-0 items-center gap-3 p-4"
                >
                    <template v-if="selected">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground"
                            aria-hidden="true"
                        >
                            <component
                                :is="templateIcon(selected.icon)"
                                class="size-4"
                            />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">
                                {{ selected.name }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ selected.category_name }} ·
                                {{ selected.description }}
                            </p>
                        </div>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="shrink-0"
                            aria-label="Change template"
                            @click="openBrowser"
                        >
                            <!-- Short label on phones so the template name stays readable. -->
                            <span class="sm:hidden">Change</span>
                            <span class="hidden sm:inline"
                                >Change template</span
                            >
                        </Button>
                    </template>
                    <button
                        v-else
                        type="button"
                        class="flex w-full items-center gap-3 rounded-md text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="openBrowser"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-md border border-dashed border-border text-muted-foreground"
                            aria-hidden="true"
                        >
                            <LayoutGrid class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold"
                                >Choose template</span
                            >
                            <span class="block text-xs text-muted-foreground">
                                Pick what you want to write, then add your
                                topic.
                            </span>
                        </span>
                        <ChevronsUpDown
                            class="size-4 shrink-0 text-muted-foreground lg:hidden"
                            aria-hidden="true"
                        />
                    </button>
                </section>

                <WorkspaceForm
                    :options="options"
                    :template-id="selectedId"
                    :available="available"
                    :generation="generation"
                />
            </div>

            <!-- Output panel (design p6 empty state). TEMPORARY A5.3 output until A5.4. -->
            <section
                aria-label="Output"
                class="flex min-h-64 flex-col rounded-lg border border-border bg-card p-4 shadow-xs sm:p-5"
            >
                <GenerationOutput
                    :generation="generation"
                    :owner-content="ownerContent"
                >
                    <template #empty>
                        <div
                            class="flex flex-1 flex-col items-center justify-center gap-2 px-2 py-8 text-center"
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
                            <p
                                class="max-w-sm text-[13px] text-muted-foreground"
                            >
                                Enter a topic, pick a tone and language, then
                                press Generate. You're charged only when it
                                completes.
                            </p>
                        </div>
                    </template>
                </GenerationOutput>
            </section>
        </div>
    </div>

    <!-- Tablet and phone: the same browser in a sheet (HLD U2). -->
    <Sheet v-model:open="sheetOpen">
        <SheetContent
            side="left"
            class="flex w-full flex-col gap-0 p-0 sm:max-w-sm"
        >
            <SheetHeader class="border-b border-border">
                <SheetTitle>Choose template</SheetTitle>
                <SheetDescription>Search or pick a category.</SheetDescription>
            </SheetHeader>
            <TemplateBrowser
                id-prefix="sheet"
                class="min-h-0 flex-1"
                :templates="options.templates"
                :categories="categories"
                :selected-id="selectedId"
                @select="select"
            />
        </SheetContent>
    </Sheet>
</template>
