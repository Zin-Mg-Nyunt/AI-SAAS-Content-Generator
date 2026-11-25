<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
import { templateHref } from '@/lib/landing';
import { useNavTarget } from '@/lib/navigation';
import { templateIcon } from '@/lib/templateIcons';
import type { TemplateSummary } from '@/types';

/**
 * Template card (HLD A4.4): icon in a tinted square, category badge, name,
 * description clamped to two lines and "Use template →" on hover. The whole card
 * is one keyboard-focusable link.
 */
const props = defineProps<{
    template: TemplateSummary;
}>();

const page = usePage();
const navTarget = useNavTarget();

const target = computed(() =>
    navTarget(templateHref(page.props.auth.user, props.template.slug)),
);
const icon = computed(() => templateIcon(props.template.icon));
</script>

<template>
    <component
        :is="target.available ? Link : 'div'"
        :href="target.available ? target.href : undefined"
        :aria-disabled="target.available ? undefined : 'true'"
        :title="target.available ? undefined : 'Coming soon'"
        class="group flex h-full flex-col gap-3 rounded-lg border border-border bg-card p-5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
        :class="
            target.available
                ? 'hover:border-primary/40 hover:shadow-sm'
                : 'cursor-not-allowed'
        "
    >
        <div class="flex items-start justify-between gap-2">
            <span
                class="flex size-9 items-center justify-center rounded-md bg-accent text-accent-foreground"
                aria-hidden="true"
            >
                <component :is="icon" class="size-4.5" />
            </span>
            <span
                class="rounded-full bg-secondary px-2 py-0.5 text-xs font-medium text-muted-foreground"
            >
                {{ template.category_name }}
            </span>
        </div>
        <h3 class="text-[15px] font-semibold">{{ template.name }}</h3>
        <p class="line-clamp-2 text-[13px] leading-5 text-muted-foreground">
            {{ template.description }}
        </p>
        <span
            v-if="target.available"
            class="mt-auto inline-flex items-center gap-1 text-[13px] font-medium text-link opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
        >
            Use template
            <ArrowRight class="size-3.5" />
        </span>
    </component>
</template>
