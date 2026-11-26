<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { FileText, WandSparkles } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import EmptyState from '@/components/EmptyState.vue';
import NavButton from '@/components/NavButton.vue';
import { Badge } from '@/components/ui/badge';
import { LANGUAGE_LABELS, relativeTime, shortDate } from '@/lib/dashboard';
import { useNavTarget } from '@/lib/navigation';
import { templateIcon } from '@/lib/templateIcons';
import type { ContentSummary } from '@/types';

/**
 * Row 3 of the dashboard (HLD U1): the last 5 items; a row opens the content,
 * "View all" opens Content History, and the empty state points to Generate.
 */
const props = defineProps<{
    items: ContentSummary[];
}>();

const navTarget = useNavTarget();
const history = computed(() => navTarget('/content'));

/** Set after mount: relative times depend on the visitor's clock (no SSR mismatch). */
const now = ref<Date | null>(null);

onMounted(() => {
    now.value = new Date();
});

const rows = computed(() =>
    props.items.map((item) => ({
        item,
        icon: templateIcon(item.template.icon),
        target: navTarget(`/content/${item.id}`),
        when:
            now.value === null
                ? shortDate(item.created_at, false, 'UTC')
                : relativeTime(item.created_at, now.value),
    })),
);
</script>

<template>
    <section
        aria-labelledby="recent-content-title"
        class="rounded-lg border border-border bg-card shadow-xs"
    >
        <div
            class="flex items-center justify-between border-b border-border px-5 py-4"
        >
            <h2 id="recent-content-title" class="text-[15px] font-semibold">
                Recent content
            </h2>
            <Link
                v-if="items.length > 0 && history.available"
                :href="history.href"
                class="rounded-sm text-[13px] font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                View all
            </Link>
        </div>

        <ul v-if="items.length > 0" class="divide-y divide-border">
            <li v-for="row in rows" :key="row.item.id">
                <component
                    :is="row.target.available ? Link : 'div'"
                    v-bind="
                        row.target.available ? { href: row.target.href } : {}
                    "
                    class="flex items-center gap-3 px-5 py-3"
                    :class="
                        row.target.available &&
                        'hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none focus-visible:ring-inset'
                    "
                >
                    <span
                        class="flex size-8 shrink-0 items-center justify-center rounded-md border border-border text-muted-foreground"
                    >
                        <component :is="row.icon" class="size-4" />
                    </span>
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span
                            class="truncate text-sm font-medium"
                            :lang="
                                row.item.language === 'my' ? 'my' : undefined
                            "
                        >
                            {{ row.item.title }}
                        </span>
                        <span class="truncate text-xs text-muted-foreground">
                            {{ row.item.template.name }}
                        </span>
                    </span>
                    <Badge
                        variant="outline"
                        class="hidden shrink-0 sm:inline-flex"
                    >
                        {{ LANGUAGE_LABELS[row.item.language] }}
                    </Badge>
                    <time
                        :datetime="row.item.created_at"
                        class="w-20 shrink-0 text-right text-xs text-muted-foreground tabular-nums"
                    >
                        {{ row.when }}
                    </time>
                </component>
            </li>
        </ul>

        <EmptyState
            v-else
            :icon="FileText"
            title="No content yet"
            description="Generate your first piece and it will appear here."
        >
            <NavButton href="/generate" size="sm">
                <WandSparkles class="size-4" />
                Generate content
            </NavButton>
        </EmptyState>
    </section>
</template>
