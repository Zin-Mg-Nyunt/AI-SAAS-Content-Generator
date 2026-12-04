<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    ChevronDown,
    LayoutTemplate,
    RotateCw,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import LandingSection from '@/components/landing/LandingSection.vue';
import LandingSectionHeader from '@/components/landing/LandingSectionHeader.vue';
import TemplateCard from '@/components/landing/TemplateCard.vue';
import NavButton from '@/components/NavButton.vue';
import { Button } from '@/components/ui/button';
import {
    filterTemplatesByCategory,
    LANDING_TEMPLATE_LIMIT,
    landingAuthLinks,
} from '@/lib/landing';
import type { LandingPageProps } from '@/types';

/**
 * Templates (HLD A4.2 §5): category chips filter instantly in the browser (all
 * active templates are already in the props); the first 12 cards show, "Show all"
 * expands in place. Empty and load-error states per HLD A4.4.
 */
const props = defineProps<{
    categories: LandingPageProps['categories'];
    templates: LandingPageProps['templates'];
    templatesError: boolean;
    settings: LandingPageProps['settings'];
}>();

const page = usePage();
const selectedCategoryId = ref<number | null>(null);
const isExpanded = ref(false);
const isRetrying = ref(false);

const filtered = computed(() =>
    filterTemplatesByCategory(props.templates, selectedCategoryId.value),
);
const visible = computed(() =>
    isExpanded.value
        ? filtered.value
        : filtered.value.slice(0, LANDING_TEMPLATE_LIMIT),
);
const links = computed(() =>
    landingAuthLinks(page.props.auth.user, props.settings),
);
const subtitle = computed(() =>
    links.value.kind === 'guest'
        ? "Choose one to start. You'll sign in first, then land right in the editor."
        : 'Choose one to start. It opens right in the editor.',
);

function selectCategory(categoryId: number | null): void {
    selectedCategoryId.value = categoryId;
    isExpanded.value = false;
}

/** Reloads only the template props (HLD A4.4 error handling). */
function retry(): void {
    router.reload({
        only: ['categories', 'templates', 'templatesError'],
        onStart: () => (isRetrying.value = true),
        onFinish: () => (isRetrying.value = false),
    });
}
</script>

<template>
    <LandingSection id="templates" tone="surface">
        <LandingSectionHeader
            title-id="templates-title"
            eyebrow="Templates"
            title="Templates for every channel"
            :subtitle="subtitle"
        />

        <div
            v-if="templatesError"
            role="alert"
            class="mx-auto flex max-w-md flex-col items-center gap-3 rounded-lg border border-border bg-card px-6 py-8 text-center shadow-sm"
        >
            <AlertCircle class="size-6 text-danger" aria-hidden="true" />
            <p class="text-sm font-medium">Couldn't load templates.</p>
            <Button variant="outline" :disabled="isRetrying" @click="retry">
                <RotateCw
                    class="size-4"
                    :class="isRetrying ? 'animate-spin' : ''"
                />
                Retry
            </Button>
        </div>

        <div
            v-else-if="templates.length === 0"
            class="rounded-lg border border-border bg-card shadow-sm"
        >
            <EmptyState
                title="Templates are coming soon"
                description="We're preparing ready-made templates for every channel."
                :icon="LayoutTemplate"
            >
                <NavButton
                    :href="
                        links.kind === 'guest'
                            ? links.getStarted
                            : links.heroPrimary
                    "
                >
                    {{
                        links.kind === 'guest'
                            ? 'Get Started'
                            : 'Start generating'
                    }}
                </NavButton>
            </EmptyState>
        </div>

        <template v-else>
            <div
                class="-mx-4 flex [scrollbar-width:none] gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:flex-wrap sm:justify-center sm:overflow-visible sm:px-0 [&::-webkit-scrollbar]:hidden"
                role="group"
                aria-label="Filter templates by category"
            >
                <button
                    v-for="chip in [
                        { id: null, name: 'All' },
                        ...categories.map((c) => ({ id: c.id, name: c.name })),
                    ]"
                    :key="chip.id ?? 'all'"
                    type="button"
                    class="h-8 shrink-0 rounded-full border px-3 text-[13px] font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    :class="
                        selectedCategoryId === chip.id
                            ? 'border-transparent bg-accent text-accent-foreground'
                            : 'border-border bg-card text-foreground hover:bg-secondary'
                    "
                    :aria-pressed="selectedCategoryId === chip.id"
                    @click="selectCategory(chip.id)"
                >
                    {{ chip.name }}
                </button>
            </div>

            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <li v-for="template in visible" :key="template.id">
                    <TemplateCard :template="template" />
                </li>
            </ul>

            <div
                v-if="!isExpanded && filtered.length > LANDING_TEMPLATE_LIMIT"
                class="flex justify-center"
            >
                <Button variant="outline" @click="isExpanded = true">
                    Show all templates ({{ filtered.length }})
                    <ChevronDown class="size-4" />
                </Button>
            </div>
        </template>
    </LandingSection>
</template>
